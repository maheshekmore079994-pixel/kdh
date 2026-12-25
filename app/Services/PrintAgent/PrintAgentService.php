<?php

namespace App\Services\PrintAgent;

use App\Exceptions\DomainException;
use App\Models\PrintAttempt;
use App\Models\PrintAttemptEvent;
use App\Models\PrintDevice;
use App\Models\PrintPairingCode;
use App\Models\ScanPrintOrder;
use App\Models\ScanPrintPart;
use App\Models\User;
use App\Services\AuditService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Server side of the print-agent contract (docs/print-agent-v1.openapi.json, semantics in docs/PRINT_AGENT.md).
 *
 * The device never decides anything about money: it can only claim one paid, unexpired, finalized artifact at a
 * time, download exactly those bytes, ask for a short print authorisation and report what the Windows spooler said.
 * Payment, refunds and manual printing stay in ScanPrintWorkflow; both paths share the part/order row locks.
 */
class PrintAgentService
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function __construct(private AuditService $audit) {}

    // ------------------------------------------------------------------ admin

    /** @return array{code: string, expires_at: CarbonInterface} */
    public function issuePairingCode(User $admin, string $deviceName): array
    {
        $groups = [];
        for ($g = 0; $g < 4; $g++) {
            $chunk = '';
            for ($i = 0; $i < 4; $i++) {
                $chunk .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
            $groups[] = $chunk;
        }
        $code = 'KDH-'.implode('-', $groups);
        $expiresAt = now()->addMinutes((int) config('print-agent.pairing_ttl_minutes'));

        DB::transaction(function () use ($code, $deviceName, $admin, $expiresAt): void {
            // One pending pairing at a time: older unused codes die when a new one is issued.
            PrintPairingCode::query()->whereNull('used_at')->where('expires_at', '>', now())->update(['expires_at' => now()]);
            PrintPairingCode::query()->create([
                'code_hash' => hash('sha256', $code),
                'device_name' => $deviceName,
                'created_by' => $admin->id,
                'expires_at' => $expiresAt,
            ]);
        });
        $this->audit->log('print-agent.pairing_code_issued', null, [], ['device_name' => $deviceName, 'expires_at' => $expiresAt->toDateTimeString()]);

        return ['code' => $code, 'expires_at' => $expiresAt];
    }

    public function setAutomatic(PrintDevice $device, bool $enabled, User $admin): void
    {
        if ($device->isRevoked()) {
            throw new DomainException(__('This device was revoked. Pair the PC again.'));
        }
        if ($enabled && $device->readyModes() === []) {
            throw new DomainException(__('The agent has not reported a tested printer yet. Finish the printer wizard on the shop PC first.'));
        }
        $old = $device->automatic_enabled;
        $device->update(['automatic_enabled' => $enabled]);
        $this->audit->log('print-agent.automatic_'.($enabled ? 'enabled' : 'disabled'), $device, ['automatic_enabled' => $old], ['automatic_enabled' => $enabled, 'by' => $admin->id]);
    }

    public function revoke(PrintDevice $device, User $admin, string $reason): void
    {
        DB::transaction(function () use ($device, $admin, $reason): void {
            $device->update(['revoked_at' => now(), 'revoked_by' => $admin->id, 'revoke_reason' => $reason, 'automatic_enabled' => false]);
            // Nothing can have been printed for a merely claimed attempt; release those. Authorised ones stay for the operator.
            foreach ($device->attempts()->where('state', PrintAttempt::CLAIMED)->lockForUpdate()->get() as $attempt) {
                $this->fail($attempt, 'expired_without_invocation', 'server', requeue: true);
            }
        });
        $this->audit->log('print-agent.device_revoked', $device, [], ['reason' => $reason]);
    }

    public function rename(PrintDevice $device, string $name): void
    {
        $device->update(['name' => $name]);
    }

    /** @return Collection<int, PrintDevice> */
    public function devices(): Collection
    {
        return PrintDevice::query()->orderByRaw('CASE WHEN revoked_at IS NULL THEN 0 ELSE 1 END')->latest('enrolled_at')->get();
    }

    /** True when at least one live device may print automatically. */
    public function automaticAvailable(): bool
    {
        return PrintDevice::query()->whereNull('revoked_at')->where('automatic_enabled', true)->exists();
    }

    // ----------------------------------------------------------------- device

    /** @return array{device: PrintDevice, token: string} */
    public function enrol(string $code, string $agentVersion): array
    {
        return DB::transaction(function () use ($code, $agentVersion): array {
            $pairing = PrintPairingCode::query()->where('code_hash', hash('sha256', trim($code)))->lockForUpdate()->first();
            if ($pairing === null) {
                throw PrintAgentException::forbidden('unknown pairing code');
            }
            if ($pairing->used_at !== null) {
                throw PrintAgentException::conflict('pairing code already used; issue a fresh one');
            }
            if ($pairing->expires_at->isPast()) {
                throw PrintAgentException::expired('pairing code expired; issue a fresh one');
            }

            $token = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
            $device = PrintDevice::query()->create([
                'name' => $pairing->device_name,
                'token_hash' => hash('sha256', $token),
                'automatic_enabled' => false,
                'agent_version' => $agentVersion,
                'enrolled_by' => $pairing->created_by,
                'enrolled_at' => now(),
            ]);
            $pairing->update(['used_at' => now(), 'print_device_id' => $device->id]);
            $this->audit->log('print-agent.device_enrolled', $device, [], ['name' => $device->name, 'agent_version' => $agentVersion]);

            return ['device' => $device, 'token' => $token];
        });
    }

    public function authenticate(?string $token): ?PrintDevice
    {
        if ($token === null || strlen($token) < 32 || strlen($token) > 256) {
            return null;
        }

        return PrintDevice::query()->where('token_hash', hash('sha256', $token))->first();
    }

    /**
     * @param  list<string>  $readyModes
     * @return array{automatic_enabled: bool, active_attempt_id: string|null, poll_after_seconds: int, server_time: string}
     */
    public function heartbeat(PrintDevice $device, string $agentVersion, string $localState, array $readyModes): array
    {
        $device->update([
            'agent_version' => $agentVersion,
            'last_heartbeat_at' => now(),
            'last_local_state' => $localState,
            'last_ready_modes' => $readyModes,
        ]);
        $active = $this->activeAttempt($device);
        $poll = (array) config('print-agent.poll_seconds');

        return [
            'automatic_enabled' => $device->automatic_enabled,
            'active_attempt_id' => $active?->id,
            'poll_after_seconds' => (int) ($device->automatic_enabled ? ($localState === 'ready' || $active ? $poll['active'] : $poll['idle']) : $poll['disabled']),
            'server_time' => now()->toRfc3339String(),
        ];
    }

    public function activeAttempt(PrintDevice $device): ?PrintAttempt
    {
        return $device->attempts()->whereNotIn('state', PrintAttempt::TERMINAL)->latest('claimed_at')->first();
    }

    /**
     * Claim the next eligible artifact for this device. Runs inside the caller's idempotency transaction.
     *
     * @param  list<string>  $readyModes
     */
    public function claim(PrintDevice $device, array $readyModes): ?PrintAttempt
    {
        if (! $device->automatic_enabled) {
            return null;
        }
        if ($busy = $this->activeAttempt($device)) {
            throw PrintAgentException::conflict(
                in_array($busy->state, [PrintAttempt::AMBIGUOUS, PrintAttempt::SPOOL_SUBMITTED], true)
                    ? 'an attempt awaits operator resolution' : 'device already holds an active attempt',
                'device_busy',
            );
        }

        $candidates = ScanPrintPart::query()
            ->whereNotNull('path')->whereNotNull('sha256')
            ->whereNull('print_attempt_id')
            ->where('print_status', 'queued')
            ->whereIn('colour', $readyModes)
            ->whereHas('order', fn ($q) => $q->where('payment_status', 'paid')->where('print_status', 'queued')->whereNull('purged_at')->where('expires_at', '>', now()))
            ->orderBy('scan_print_order_id')->orderBy('position')
            ->get();

        foreach ($candidates as $candidate) {
            $order = ScanPrintOrder::query()->lockForUpdate()->find($candidate->scan_print_order_id);
            if ($order === null || $order->payment_status !== 'paid' || $order->print_status !== 'queued' || ! $order->available()) {
                continue;
            }
            $parts = $order->parts()->lockForUpdate()->get();
            $part = $parts->firstWhere('id', $candidate->id);
            if ($part === null || $part->print_status !== 'queued' || $part->print_attempt_id !== null) {
                continue;
            }
            // Documents of one order print strictly in sequence: an earlier unfinished document holds the later ones.
            if ($parts->contains(fn (ScanPrintPart $p): bool => $p->position < $part->position && $p->print_status !== 'completed')) {
                continue;
            }

            $attempt = PrintAttempt::query()->create([
                'print_device_id' => $device->id,
                'scan_print_order_id' => $order->id,
                'scan_print_part_id' => $part->id,
                'artifact_id' => $part->artifact_id,
                'state' => PrintAttempt::CLAIMED,
                'claimed_at' => now(),
            ]);
            $part->update(['print_status' => 'printing', 'printing_by' => null, 'print_attempts' => $part->print_attempts + 1, 'print_attempt_id' => $attempt->id]);
            $order->update(['print_status' => 'printing', 'printing_by' => null, 'print_attempts' => $order->print_attempts + 1]);
            $this->event($attempt, PrintAttempt::CLAIMED, null, null, 'server');

            return $attempt;
        }

        return null;
    }

    public function attemptFor(PrintDevice $device, string $attemptId): PrintAttempt
    {
        $attempt = PrintAttempt::query()->whereKey($attemptId)->where('print_device_id', $device->id)->first();
        if ($attempt === null) {
            throw PrintAgentException::notFound();
        }

        return $attempt;
    }

    /** @return array<string, mixed> */
    public function attemptPayload(PrintAttempt $attempt): array
    {
        $part = $attempt->part;
        $order = $attempt->order;

        return [
            'attempt_id' => $attempt->id,
            'state' => $attempt->state,
            'artifact' => [
                'artifact_id' => $part->artifact_id,
                'order_id' => $order->id,
                'position' => $part->position,
                'sha256' => (string) $part->sha256,
                'byte_length' => $part->byte_length,
                'page_count' => $part->pages,
                'copies' => $part->copies,
                'mode' => $part->colour,
                'paper' => 'A4',
                'orientation' => $part->orientation,
                'sides' => 'simplex',
                'fit' => 'fit',
                'expires_at' => $order->expires_at->toRfc3339String(),
            ],
            'start_before' => $attempt->start_before?->toRfc3339String(),
        ];
    }

    /** Absolute path of the claimed bytes, after revalidating ownership, state and expiry. */
    public function contentPath(PrintAttempt $attempt): string
    {
        if (! in_array($attempt->state, PrintAttempt::DOWNLOADABLE, true)) {
            throw PrintAgentException::conflict('attempt no longer downloadable');
        }
        $order = $attempt->order;
        $part = $attempt->part;
        if (! $order->available() || $part->path === null) {
            throw PrintAgentException::expired('artifact expired');
        }
        if (! Storage::disk('private')->exists($part->path)) {
            throw new PrintAgentException(503, 'unavailable', 'artifact storage unavailable');
        }

        return Storage::disk('private')->path($part->path);
    }

    /** Pre-submission authorisation. Runs inside the caller's idempotency transaction. */
    public function begin(PrintDevice $device, PrintAttempt $attempt, string $sha256): PrintAttempt
    {
        $locked = PrintAttempt::query()->lockForUpdate()->findOrFail($attempt->id);
        if (! $device->automatic_enabled) {
            throw PrintAgentException::forbidden('automatic printing disabled');
        }
        if ($locked->state !== PrintAttempt::CLAIMED) {
            throw PrintAgentException::conflict('attempt is '.$locked->state);
        }
        $order = $locked->order;
        $part = $locked->part;
        if (! $order->available() || $part->path === null) {
            throw PrintAgentException::expired('artifact expired');
        }
        if (! hash_equals((string) $part->sha256, $sha256)) {
            throw PrintAgentException::validation('sha256 does not match artifact');
        }
        $window = now()->addSeconds((int) config('print-agent.begin_window_seconds'));
        $startBefore = $window->lt($order->expires_at) ? $window : $order->expires_at->copy();
        $locked->update(['state' => PrintAttempt::AUTHORIZED, 'authorized_at' => now(), 'start_before' => $startBefore]);
        $this->event($locked, PrintAttempt::AUTHORIZED, null, null, 'server');

        return $locked;
    }

    /**
     * Device-reported event. Runs inside the caller's idempotency transaction.
     *
     * @param  array{state: string, reason?: string|null, evidence?: array<string, int|null>|null}  $event
     */
    public function recordEvent(PrintDevice $device, PrintAttempt $attempt, array $event): PrintAttempt
    {
        $locked = PrintAttempt::query()->lockForUpdate()->findOrFail($attempt->id);
        $state = $event['state'];
        $allowedFrom = match ($state) {
            PrintAttempt::SPOOL_SUBMITTED => [PrintAttempt::AUTHORIZED],
            PrintAttempt::PRINTED => [PrintAttempt::AUTHORIZED, PrintAttempt::SPOOL_SUBMITTED],
            PrintAttempt::FAILED => [PrintAttempt::CLAIMED, PrintAttempt::AUTHORIZED],
            PrintAttempt::AMBIGUOUS => [PrintAttempt::AUTHORIZED, PrintAttempt::SPOOL_SUBMITTED],
            default => [],
        };
        if (! in_array($locked->state, $allowedFrom, true)) {
            throw PrintAgentException::conflict(sprintf('event %s not allowed from %s', $state, $locked->state));
        }

        $evidence = $event['evidence'] ?? null;
        $locked->update([
            'state' => $state,
            'reason' => $event['reason'] ?? null,
            'reported_at' => now(),
            'spooler_job_id' => $evidence['spooler_job_id'] ?? $locked->spooler_job_id,
            'spooler_status' => $evidence['spooler_status'] ?? $locked->spooler_status,
            'engine_exit_code' => $evidence['engine_exit_code'] ?? $locked->engine_exit_code,
        ]);
        $this->event($locked, $state, $event['reason'] ?? null, $evidence, 'device');

        if ($state === PrintAttempt::PRINTED) {
            $this->finishPart($locked);
            $this->audit->log('scan-print.auto_printed', $locked->order, [], ['attempt_id' => $locked->id, 'part' => $locked->part->position, 'device' => $device->name]);
        } elseif ($state === PrintAttempt::FAILED) {
            $this->releasePart($locked, 'failed');
            $this->audit->log('scan-print.auto_print_failed', $locked->order, [], ['attempt_id' => $locked->id, 'part' => $locked->part->position, 'reason' => $locked->reason, 'device' => $device->name]);
        } elseif ($state === PrintAttempt::AMBIGUOUS) {
            $this->audit->log('scan-print.auto_print_ambiguous', $locked->order, [], ['attempt_id' => $locked->id, 'part' => $locked->part->position, 'reason' => $locked->reason, 'device' => $device->name]);
        }

        return $locked;
    }

    // --------------------------------------------------------------- operator

    /** Operator settles an attempt after inspecting the printer: 'completed' (paper came out) or 'retry' (print again). */
    public function resolve(PrintAttempt $attempt, User $operator, string $resolution, ?string $note = null): void
    {
        DB::transaction(function () use ($attempt, $operator, $resolution, $note): void {
            $locked = PrintAttempt::query()->lockForUpdate()->findOrFail($attempt->id);
            if (! in_array($locked->state, PrintAttempt::OPERATOR_RESOLVABLE, true)) {
                throw new DomainException(__('This print attempt is already settled.'));
            }
            if ($locked->state === PrintAttempt::AUTHORIZED && $locked->start_before?->isFuture()) {
                throw new DomainException(__('The shop PC may still be printing this. Wait until :t and check again.', ['t' => $locked->start_before->format('h:i A')]));
            }
            $state = $resolution === 'completed' ? PrintAttempt::RESOLVED_COMPLETED : PrintAttempt::RESOLVED_RETRY;
            $locked->update(['state' => $state, 'resolved_by' => $operator->id, 'resolved_at' => now(), 'resolution_note' => $note]);
            $this->event($locked, $state, null, null, 'operator');
            if ($state === PrintAttempt::RESOLVED_COMPLETED) {
                $this->finishPart($locked);
            } else {
                $this->releasePart($locked, 'queued');
            }
            $this->audit->log('scan-print.attempt_resolved', $locked->order, ['state' => $attempt->state], ['state' => $state, 'attempt_id' => $locked->id, 'part' => $locked->part->position], $note);
        });
    }

    /** Put a failed document back in the automatic queue (no new payment, new attempt id when claimed). */
    public function requeue(ScanPrintPart $part, User $operator): void
    {
        DB::transaction(function () use ($part, $operator): void {
            $order = ScanPrintOrder::query()->lockForUpdate()->findOrFail($part->scan_print_order_id);
            $locked = ScanPrintPart::query()->lockForUpdate()->findOrFail($part->id);
            if ($locked->print_status !== 'failed' || $locked->print_attempt_id !== null || $order->payment_status !== 'paid' || ! $order->available()) {
                throw new DomainException(__('This document cannot be re-queued.'));
            }
            $locked->update(['print_status' => 'queued', 'printing_by' => null]);
            $order->update(['print_status' => 'queued', 'printing_by' => null]);
            $this->audit->log('scan-print.requeued', $order, [], ['part' => $locked->position, 'by' => $operator->id]);
        });
    }

    /** Release claims that never reached `begin` in time (nothing can have been printed) and claims on expired orders. */
    public function releaseStale(): int
    {
        $deadline = now()->subSeconds((int) config('print-agent.claim_timeout_seconds'));
        $count = 0;
        $ids = PrintAttempt::query()->where('state', PrintAttempt::CLAIMED)
            ->where(fn ($q) => $q->where('claimed_at', '<=', $deadline)
                ->orWhereHas('order', fn ($o) => $o->where('expires_at', '<=', now())->orWhereNotNull('purged_at'))
                ->orWhereHas('device', fn ($d) => $d->whereNotNull('revoked_at')))
            ->pluck('id');
        foreach ($ids as $id) {
            DB::transaction(function () use ($id, &$count): void {
                $attempt = PrintAttempt::query()->lockForUpdate()->whereKey($id)->first();
                if ($attempt !== null && $attempt->state === PrintAttempt::CLAIMED) {
                    $this->fail($attempt, 'expired_without_invocation', 'server', requeue: true);
                    $count++;
                }
            });
        }

        return $count;
    }

    // ---------------------------------------------------------------- helpers

    private function fail(PrintAttempt $attempt, string $reason, string $source, bool $requeue): void
    {
        $attempt->update(['state' => PrintAttempt::FAILED, 'reason' => $reason, 'reported_at' => now()]);
        $this->event($attempt, PrintAttempt::FAILED, $reason, null, $source);
        $this->releasePart($attempt, $requeue ? 'queued' : 'failed');
    }

    /** Part printed: mark it and roll the order forward (next document or completed). */
    private function finishPart(PrintAttempt $attempt): void
    {
        $part = ScanPrintPart::query()->lockForUpdate()->findOrFail($attempt->scan_print_part_id);
        $order = ScanPrintOrder::query()->lockForUpdate()->findOrFail($attempt->scan_print_order_id);
        $part->update(['print_status' => 'completed', 'printing_by' => null, 'print_attempt_id' => null]);
        $allDone = $order->parts()->where('print_status', '!=', 'completed')->doesntExist();
        $order->update(['print_status' => $allDone ? 'completed' : 'queued', 'printing_by' => null]);
    }

    /** Part not printed: hand it back as queued (safe to auto-retry) or failed (operator decides). */
    private function releasePart(PrintAttempt $attempt, string $status): void
    {
        $part = ScanPrintPart::query()->lockForUpdate()->findOrFail($attempt->scan_print_part_id);
        $order = ScanPrintOrder::query()->lockForUpdate()->findOrFail($attempt->scan_print_order_id);
        if ($part->print_attempt_id === $attempt->id) {
            $part->update(['print_status' => $status, 'printing_by' => null, 'print_attempt_id' => null]);
            if ($order->print_status === 'printing' && $order->printing_by === null) {
                $order->update(['print_status' => $status, 'printing_by' => null]);
            }
        }
    }

    /** @param  array<string, int|null>|null  $evidence */
    private function event(PrintAttempt $attempt, string $state, ?string $reason, ?array $evidence, string $source): void
    {
        PrintAttemptEvent::query()->create([
            'print_attempt_id' => $attempt->id,
            'state' => $state,
            'reason' => $reason,
            'evidence' => $evidence,
            'source' => $source,
            'created_at' => now(),
        ]);
    }
}

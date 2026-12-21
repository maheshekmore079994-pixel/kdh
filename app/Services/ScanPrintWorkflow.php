<?php

namespace App\Services;

use App\Models\ScanPrintOrder;
use App\Models\ScanPrintPart;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ScanPrintWorkflow
{
    public function transition(ScanPrintOrder $order, User $operator, string $action, ?string $reference = null, ?int $partId = null): void
    {
        DB::transaction(function () use ($order, $operator, $action, $reference, $partId): void {
            $locked = ScanPrintOrder::query()->lockForUpdate()->findOrFail($order->id);
            if ($locked->colour === 'mixed') {
                $this->transitionBatch($locked, $operator, $action, $reference, $partId);

                return;
            }
            $state = $locked->print_status;
            $changes = match ($action) {
                'pay' => $locked->available() && $state === 'queued' && $locked->payment_status === 'pending'
                    ? $this->payment($locked, $operator, $reference) : null,
                'start' => $locked->available() && in_array($state, ['queued', 'failed'], true) && $locked->payment_status === 'paid'
                    && Storage::disk('private')->exists((string) $locked->path)
                    ? ['print_status' => 'printing', 'printing_by' => $operator->id, 'print_attempts' => $locked->print_attempts + 1] : null,
                'complete', 'fail' => $state === 'printing' && $locked->printing_by === $operator->id
                    ? ['print_status' => $action === 'complete' ? 'completed' : 'failed'] : null,
                'cancel' => in_array($state, ['queued', 'failed'], true) && $locked->payment_status === 'pending'
                    ? ['print_status' => 'cancelled'] : null,
                default => null,
            };

            if ($changes === null) {
                throw ValidationException::withMessages(['order' => 'This action is no longer available for the order. Refresh and check its status.']);
            }

            $locked->update($changes);
            app(AuditService::class)->log('scan-print.'.$action, $locked, [], [
                'payment_status' => $locked->payment_status,
                'print_status' => $locked->print_status,
                'print_attempts' => $locked->print_attempts,
            ]);
        });
    }

    private function transitionBatch(ScanPrintOrder $order, User $operator, string $action, ?string $reference, ?int $partId): void
    {
        $parts = $order->parts()->lockForUpdate()->get();
        $next = $parts->first(fn (ScanPrintPart $part): bool => $part->print_status !== 'completed');
        $valid = false;

        if ($action === 'pay' && $partId === null && $order->available() && $order->payment_status === 'pending' && $order->print_status === 'queued'
            && $parts->isNotEmpty() && $parts->every(fn (ScanPrintPart $part): bool => $part->path !== null && Storage::disk('private')->exists($part->path))) {
            $release = config('print-agent.api_enabled') && config('print-agent.auto_release')
                && $parts->every(fn (ScanPrintPart $part): bool => $part->agent_ready)
                && DB::table('print_agent_devices')->where('shop_slot', 1)->whereNotNull('token_hash')->whereNull('revoked_at')->where('automatic_enabled', true)->exists();
            $order->update(array_merge($this->payment($order, $operator, $reference), ['dispatch_mode' => $release ? 'agent' : 'manual']));
            $valid = true;
        } elseif ($action === 'cancel' && $partId === null && $order->payment_status === 'pending' && $order->print_status === 'queued') {
            $order->parts()->update(['print_status' => 'cancelled']);
            $order->update(['print_status' => 'cancelled']);
            $valid = true;
        } elseif ($next instanceof ScanPrintPart && $partId === $next->id && $order->payment_status === 'paid') {
            if ($order->dispatch_mode === 'agent') {
                $valid = $this->resolveAgentPart($order, $next, $action);
            } elseif ($action === 'start' && $order->available() && in_array($next->print_status, ['queued', 'failed'], true)
                && $next->path !== null && Storage::disk('private')->exists($next->path)) {
                $next->update(['print_status' => 'printing', 'printing_by' => $operator->id, 'print_attempts' => $next->print_attempts + 1]);
                $order->update(['print_status' => 'printing', 'printing_by' => $operator->id, 'print_attempts' => $order->print_attempts + 1]);
                $valid = true;
            } elseif (in_array($action, ['complete', 'fail'], true) && $next->print_status === 'printing' && $next->printing_by === $operator->id) {
                $next->update(['print_status' => $action === 'complete' ? 'completed' : 'failed', 'printing_by' => null]);
                $allComplete = $parts->every(fn (ScanPrintPart $part): bool => $part->print_status === 'completed');
                $order->update(['print_status' => $action === 'fail' ? 'failed' : ($allComplete ? 'completed' : 'queued'), 'printing_by' => null]);
                $valid = true;
            }
        }

        if (! $valid) {
            throw ValidationException::withMessages(['order' => 'This action is no longer available. Check the payment and first unfinished print part.']);
        }

        app(AuditService::class)->log('scan-print.'.$action, $order, [], [
            'part_id' => $partId,
            'payment_status' => $order->payment_status,
            'print_status' => $order->print_status,
            'print_attempts' => $order->print_attempts,
        ]);
    }

    private function resolveAgentPart(ScanPrintOrder $order, ScanPrintPart $part, string $action): bool
    {
        if (! in_array($action, ['resolve-complete', 'resolve-retry'], true) || $part->print_status !== 'failed') {
            return false;
        }
        $attempt = DB::table('print_agent_attempts')->where('part_id', $part->id)->latest('attempt_number')->lockForUpdate()->first();
        if ($attempt === null || ! in_array($attempt->state, ['ambiguous', 'failed_before_submission'], true)) {
            return false;
        }
        if ($action === 'resolve-complete' && $attempt->state !== 'ambiguous') {
            return false;
        }
        if ($action === 'resolve-retry' && ! $order->available()) {
            return false;
        }
        $state = $action === 'resolve-complete' ? 'operator_resolved_completed' : 'operator_resolved_retry';
        DB::table('print_agent_attempts')->where('id', $attempt->id)->update(['state' => $state, 'updated_at' => now()]);
        app(PrintAgentProtocol::class)->record((string) $attempt->id, $state);
        $part->update(['print_status' => $action === 'resolve-complete' ? 'completed' : 'queued']);
        $order->update(['print_status' => $order->parts()->where('print_status', '!=', 'completed')->exists() ? 'queued' : 'completed']);

        return true;
    }

    /** @return array<string, mixed> */
    private function payment(ScanPrintOrder $order, User $operator, ?string $reference): array
    {
        $reference = $order->payment_method === 'upi' ? strtoupper(trim((string) $reference)) : null;

        if ($order->payment_method === 'upi' && (! preg_match('/^[A-Z0-9-]{6,100}$/D', (string) $reference)
            || ScanPrintOrder::query()->where('payment_reference', $reference)->exists())) {
            throw ValidationException::withMessages(['reference' => 'Enter a unique verified UPI transaction reference.']);
        }

        return [
            'payment_status' => 'paid',
            'paid_by' => $operator->id,
            'paid_at' => now(),
            'payment_reference' => $reference,
        ];
    }
}

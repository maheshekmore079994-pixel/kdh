<?php

namespace App\Services;

use App\Models\ScanPrintOrder;
use App\Models\ScanPrintPart;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use stdClass;

class PrintAgentProtocol
{
    public const ACTIVE = ['claimed', 'submission_authorized', 'spool_submitted'];

    public static function reject(int $status, string $code, string $message): never
    {
        throw new HttpResponseException(response()->json(['code' => $code, 'message' => $message], $status)->header('Cache-Control', 'no-store'));
    }

    public function gate(Request $request): void
    {
        if (! config('print-agent.api_enabled') || (! app()->environment('local', 'testing') && ! $request->secure())) {
            self::reject(403, 'forbidden', 'Print agent API is not available.');
        }
    }

    /** @param array<string,mixed> $rules
     * @return array<string,mixed>
     */
    public function validate(Request $request, array $rules): array
    {
        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            self::reject(422, 'validation_failed', 'Invalid print agent request.');
        }

        return $validator->validated();
    }

    public function device(Request $request): stdClass
    {
        $token = $request->bearerToken();
        if (! is_string($token) || strlen($token) < 32 || strlen($token) > 256) {
            self::reject(401, 'unauthenticated', 'Device authentication required.');
        }
        $device = DB::table('print_agent_devices')->where('token_hash', hash('sha256', $token))->lockForUpdate()->first();
        if ($device === null) {
            self::reject(401, 'unauthenticated', 'Device authentication required.');
        }
        if ($device->revoked_at !== null) {
            self::reject(403, 'forbidden', 'Device revoked.');
        }

        return $device;
    }

    public function active(string $deviceId): ?stdClass
    {
        return DB::table('print_agent_attempts')->where('device_id', $deviceId)->whereIn('state', self::ACTIVE)->first();
    }

    public function enabled(stdClass $device): bool
    {
        return (bool) $device->automatic_enabled && $device->revoked_at === null && config('print-agent.api_enabled') && config('print-agent.auto_release') && config('scan-print.enabled');
    }

    /** @param callable(stdClass):array{0:int,1:array<string,mixed>|null} $operation
     * @return array{0:int,1:array<string,mixed>|null}
     */
    public function idempotent(Request $request, string $endpoint, callable $operation): array
    {
        $key = $request->header('Idempotency-Key');
        if (! is_string($key) || ! Str::isUuid($key)) {
            self::reject(422, 'validation_failed', 'A UUID idempotency key is required.');
        }
        $hash = hash('sha256', $request->getContent());

        return DB::transaction(function () use ($request, $endpoint, $operation, $key, $hash): array {
            $device = $this->device($request);
            $query = DB::table('print_agent_requests')->where('device_id', $device->id)->where('endpoint', $endpoint)->where('request_key', $key);
            $existing = $query->first();
            if ($existing !== null) {
                if (! hash_equals((string) $existing->body_hash, $hash)) {
                    self::reject(409, 'idempotency_conflict', 'Idempotency key already used with a different request.');
                }

                return [(int) $existing->status, $existing->result === null ? null : json_decode((string) $existing->result, true, 512, JSON_THROW_ON_ERROR)];
            }
            [$status, $result] = $operation($device);
            DB::table('print_agent_requests')->insert([
                'device_id' => $device->id, 'endpoint' => $endpoint, 'request_key' => $key, 'body_hash' => $hash,
                'status' => $status, 'result' => $result === null ? null : json_encode($result, JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now(),
            ]);

            return [$status, $result];
        }, 3);
    }

    public function owned(stdClass $device, string $id): stdClass
    {
        $attempt = DB::table('print_agent_attempts')->where('id', $id)->where('device_id', $device->id)->first();
        if ($attempt === null) {
            self::reject(404, 'not_found', 'Attempt not found.');
        }

        return $attempt;
    }

    /** @return array<string,mixed> */
    public function representation(stdClass $attempt): array
    {
        return [
            'attempt_id' => $attempt->id,
            'state' => $attempt->state,
            'artifact' => json_decode((string) $attempt->artifact, true, 512, JSON_THROW_ON_ERROR),
            'start_before' => $attempt->start_before === null ? null : Carbon::parse($attempt->start_before)->toIso8601String(),
        ];
    }

    /** @return array{0:ScanPrintOrder,1:ScanPrintPart} */
    public function lockArtifact(stdClass $attempt): array
    {
        $candidate = ScanPrintPart::query()->find((int) $attempt->part_id);
        if ($candidate === null || $candidate->scan_print_order_id === null) {
            self::reject(404, 'not_found', 'Print artifact not found.');
        }
        $order = ScanPrintOrder::query()->lockForUpdate()->findOrFail($candidate->scan_print_order_id);
        $part = $order->parts()->whereKey($candidate->id)->lockForUpdate()->firstOrFail();

        return [$order, $part];
    }

    public function verifyContent(ScanPrintOrder $order, ScanPrintPart $part): string
    {
        if (! $order->available()) {
            self::reject(410, 'expired', 'Print artifact expired.');
        }
        if ($order->payment_status !== 'paid' || $order->dispatch_mode !== 'agent' || ! $part->agent_ready || $part->path === null || $part->sha256 === null) {
            self::reject(409, 'conflict', 'Print artifact is not eligible.');
        }
        $disk = Storage::disk('private');
        if (! $disk->exists($part->path) || $disk->size($part->path) !== $part->byte_length) {
            self::reject(409, 'conflict', 'Print artifact unavailable.');
        }
        $path = $disk->path($part->path);
        $digest = hash_file('sha256', $path);
        if ($digest === false || ! hash_equals($part->sha256, $digest)) {
            self::reject(409, 'conflict', 'Print artifact integrity check failed.');
        }

        return $path;
    }

    /** @param array<int,string> $modes
     * @return array{0:int,1:array<string,mixed>|null}
     */
    public function claim(stdClass $device, array $modes): array
    {
        if (! $this->enabled($device)) {
            return [204, null];
        }
        if ($this->active((string) $device->id) !== null) {
            self::reject(409, 'device_busy', 'Reconcile the active attempt first.');
        }
        $ready = json_decode((string) $device->ready_modes, true) ?: [];
        if ($device->heartbeat_at === null || Carbon::parse($device->heartbeat_at)->lt(now()->subMinutes(2)) || $device->local_state !== 'ready') {
            return [204, null];
        }
        $modes = array_values(array_intersect($modes, $ready));
        if ($modes === []) {
            return [204, null];
        }
        // Lock parent before child, as in the manual workflow. A device row is already locked.
        $orders = ScanPrintOrder::query()->where('dispatch_mode', 'agent')->where('payment_status', 'paid')
            ->where('print_status', 'queued')->where('expires_at', '>', now())->whereNull('purged_at')->orderBy('id')->limit(100)->get();
        foreach ($orders as $candidate) {
            $order = ScanPrintOrder::query()->lockForUpdate()->findOrFail($candidate->id);
            if ($order->dispatch_mode !== 'agent' || $order->payment_status !== 'paid' || $order->print_status !== 'queued' || ! $order->available()) {
                continue;
            }
            $part = $order->parts()->lockForUpdate()->get()->first(fn (ScanPrintPart $part): bool => $part->print_status !== 'completed');
            if (! $part instanceof ScanPrintPart || $part->print_status !== 'queued' || ! $part->agent_ready || ! in_array($part->colour, $modes, true)) {
                continue;
            }
            $this->verifyContent($order, $part);
            $artifact = [
                'artifact_id' => $part->artifact_id, 'order_id' => $order->id, 'position' => $part->position,
                'sha256' => $part->sha256, 'byte_length' => $part->byte_length, 'page_count' => $part->pages,
                'copies' => $part->copies, 'mode' => $part->colour, 'paper' => 'A4', 'orientation' => $part->orientation,
                'sides' => 'simplex', 'fit' => 'fit', 'expires_at' => $order->expires_at->toIso8601String(),
            ];
            $id = (string) Str::uuid();
            DB::table('print_agent_attempts')->insert([
                'id' => $id, 'device_id' => $device->id, 'part_id' => $part->id, 'attempt_number' => $part->print_attempts + 1, 'state' => 'claimed',
                'artifact' => json_encode($artifact, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $part->update(['print_status' => 'printing', 'printing_by' => null, 'print_attempts' => $part->print_attempts + 1]);
            $order->update(['print_status' => 'printing', 'printing_by' => null, 'print_attempts' => $order->print_attempts + 1]);
            $this->record($id, 'claimed');

            return [200, ['attempt_id' => $id, 'state' => 'claimed', 'artifact' => $artifact, 'start_before' => null]];
        }

        return [204, null];
    }

    /** @return array{0:int,1:array<string,mixed>} */
    public function begin(stdClass $device, string $id, string $digest): array
    {
        $attempt = $this->owned($device, $id);
        [$order, $part] = $this->lockArtifact($attempt);
        if (! $this->enabled($device) || $attempt->state !== 'claimed' || $part->print_status !== 'printing' || $part->printing_by !== null || ! hash_equals((string) $part->sha256, $digest)) {
            self::reject(409, 'conflict', 'Submission is not authorized.');
        }
        if ($device->heartbeat_at === null || Carbon::parse($device->heartbeat_at)->lt(now()->subMinutes(2))
            || ! in_array($device->local_state, ['ready', 'busy'], true)
            || ! in_array($part->colour, json_decode((string) $device->ready_modes, true) ?: [], true)) {
            self::reject(409, 'conflict', 'Printer readiness is no longer confirmed.');
        }
        $this->verifyContent($order, $part);
        $deadline = now()->addSeconds(30);
        if ($order->expires_at->lt($deadline)) {
            $deadline = $order->expires_at;
        }
        if ($deadline->lte(now())) {
            self::reject(410, 'expired', 'Print artifact expired.');
        }
        DB::table('print_agent_attempts')->where('id', $id)->update(['state' => 'submission_authorized', 'start_before' => $deadline, 'updated_at' => now()]);
        $this->record($id, 'submission_authorized');

        return [200, ['attempt_id' => $id, 'state' => 'submission_authorized', 'start_before' => $deadline->toIso8601String()]];
    }

    /** @param array<string,mixed> $data
     * @return array{0:int,1:array<string,mixed>}
     */
    public function event(stdClass $device, string $id, array $data): array
    {
        $attempt = $this->owned($device, $id);
        [$order, $part] = $this->lockArtifact($attempt);
        $state = (string) $data['state'];
        $allowed = match ($attempt->state) {
            'claimed' => ['failed_before_submission'],
            'submission_authorized' => ['spool_submitted', 'failed_before_submission', 'ambiguous'],
            'spool_submitted' => ['spooler_reported_printed', 'ambiguous'],
            default => [],
        };
        if (! in_array($state, $allowed, true) || $order->dispatch_mode !== 'agent' || $part->print_status !== 'printing' || $part->printing_by !== null) {
            self::reject(409, 'conflict', 'Attempt transition is not permitted.');
        }
        $evidence = $data['evidence'] ?? null;
        $reason = $data['reason'] ?? null;
        if ($state === 'spooler_reported_printed') {
            $oldEvidence = json_decode((string) $attempt->evidence, true);
            if (($oldEvidence['spooler_job_id'] ?? null) !== ($evidence['spooler_job_id'] ?? null)
                || (((int) ($evidence['spooler_status'] ?? 0)) & (128 | 4096)) === 0) {
                self::reject(409, 'conflict', 'Positive evidence for the attributed spooler job is required.');
            }
        }
        DB::table('print_agent_attempts')->where('id', $id)->update([
            'state' => $state, 'reason' => $reason, 'evidence' => $evidence === null ? null : json_encode($evidence, JSON_THROW_ON_ERROR), 'updated_at' => now(),
        ]);
        $this->record($id, $state, $reason, $evidence);
        if ($state === 'spooler_reported_printed') {
            $part->update(['print_status' => 'completed']);
            $order->update(['print_status' => $order->parts()->where('print_status', '!=', 'completed')->exists() ? 'queued' : 'completed']);
        } elseif (in_array($state, ['ambiguous', 'failed_before_submission'], true)) {
            $part->update(['print_status' => 'failed']);
            $order->update(['print_status' => 'failed']);
        }

        return [200, ['attempt_id' => $id, 'state' => $state]];
    }

    /** @param array<string,mixed>|null $evidence */
    public function record(string $id, string $state, ?string $reason = null, ?array $evidence = null): void
    {
        DB::table('print_agent_events')->insert([
            'attempt_id' => $id, 'state' => $state, 'reason' => $reason, 'evidence' => $evidence === null ? null : json_encode($evidence, JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Services\PrintAgentProtocol;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

class PrintAgentController extends Controller
{
    public function __construct(private PrintAgentProtocol $protocol) {}

    /** @param array<string,mixed>|null $data */
    private function reply(int $status, ?array $data): Response
    {
        if ($status === 204) {
            return response('', 204, ['Retry-After' => '5', 'Cache-Control' => 'no-store']);
        }

        return response()->json($data, $status)->header('Cache-Control', 'no-store');
    }

    public function enroll(Request $request): Response
    {
        $this->protocol->gate($request);
        $data = $this->protocol->validate($request, ['pairing_code' => ['required', 'string', 'min:16', 'max:128'], 'agent_version' => ['required', 'string', 'max:32']]);

        return DB::transaction(function () use ($data): Response {
            $device = DB::table('print_agent_devices')->where('pairing_hash', hash('sha256', (string) $data['pairing_code']))->lockForUpdate()->first();
            if ($device === null || $device->revoked_at !== null || $device->token_hash !== null || $device->shop_slot === null) {
                PrintAgentProtocol::reject(403, 'forbidden', 'Pairing code invalid or already used.');
            }
            if ($device->pairing_expires_at === null || Carbon::parse($device->pairing_expires_at)->lte(now())) {
                PrintAgentProtocol::reject(410, 'expired', 'Pairing code expired.');
            }
            $token = bin2hex(random_bytes(32));
            DB::table('print_agent_devices')->where('id', $device->id)->update([
                'pairing_hash' => null, 'pairing_expires_at' => null, 'token_hash' => hash('sha256', $token),
                'agent_version' => $data['agent_version'], 'automatic_enabled' => false, 'updated_at' => now(),
            ]);

            return $this->reply(201, ['device_id' => $device->id, 'device_token' => $token, 'automatic_enabled' => false]);
        });
    }

    private function authenticate(Request $request): void
    {
        $this->protocol->gate($request);
        DB::transaction(fn (): stdClass => $this->protocol->device($request));
    }

    public function heartbeat(Request $request): Response
    {
        $this->authenticate($request);
        $data = $this->protocol->validate($request, [
            'agent_version' => ['required', 'string', 'max:32'], 'local_state' => ['required', Rule::in(['paused', 'blocked', 'ready', 'busy'])],
            'ready_modes' => ['present', 'array', 'list', 'max:2'], 'ready_modes.*' => ['required', 'distinct', Rule::in(['bw', 'colour'])],
        ]);

        return DB::transaction(function () use ($request, $data): Response {
            $device = $this->protocol->device($request);
            DB::table('print_agent_devices')->where('id', $device->id)->update([
                'heartbeat_at' => now(), 'ready_modes' => json_encode($data['ready_modes'], JSON_THROW_ON_ERROR),
                'agent_version' => $data['agent_version'], 'local_state' => $data['local_state'], 'updated_at' => now(),
            ]);

            return $this->reply(200, [
                'automatic_enabled' => $this->protocol->enabled($device),
                'active_attempt_id' => $this->protocol->active((string) $device->id)?->id,
                'poll_after_seconds' => 5, 'server_time' => now()->toIso8601String(),
            ]);
        });
    }

    public function claim(Request $request): Response
    {
        $this->authenticate($request);
        $data = $this->protocol->validate($request, ['ready_modes' => ['required', 'array', 'list', 'min:1', 'max:2'], 'ready_modes.*' => ['required', 'distinct', Rule::in(['bw', 'colour'])]]);

        return $this->reply(...$this->protocol->idempotent($request, 'claims', fn (stdClass $device): array => $this->protocol->claim($device, $data['ready_modes'])));
    }

    public function read(Request $request, string $attempt_id): Response
    {
        $this->protocol->gate($request);

        return DB::transaction(fn (): Response => $this->reply(200, $this->protocol->representation($this->protocol->owned($this->protocol->device($request), $attempt_id))));
    }

    public function content(Request $request, string $attempt_id): Response
    {
        $this->protocol->gate($request);

        return DB::transaction(function () use ($request, $attempt_id): Response {
            $device = $this->protocol->device($request);
            $attempt = $this->protocol->owned($device, $attempt_id);
            [$order, $part] = $this->protocol->lockArtifact($attempt);
            if (! $this->protocol->enabled($device) || $attempt->state !== 'claimed' || $part->print_status !== 'printing' || $part->printing_by !== null) {
                PrintAgentProtocol::reject(409, 'conflict', 'Artifact download is not authorized.');
            }
            $path = $this->protocol->verifyContent($order, $part);

            return response()->file($path, ['Content-Type' => 'application/pdf', 'Content-Length' => (string) $part->byte_length, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
        });
    }

    public function begin(Request $request, string $attempt_id): Response
    {
        $this->authenticate($request);
        $data = $this->protocol->validate($request, ['sha256' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D']]);

        return $this->reply(...$this->protocol->idempotent($request, 'begin/'.$attempt_id, fn (stdClass $device): array => $this->protocol->begin($device, $attempt_id, (string) $data['sha256'])));
    }

    public function event(Request $request, string $attempt_id): Response
    {
        $this->authenticate($request);
        $spool = in_array($request->input('state'), ['spool_submitted', 'spooler_reported_printed'], true);
        $failure = $request->input('state') === 'failed_before_submission';
        $reasons = $failure
            ? ['printer_not_ready', 'mapping_invalid', 'digest_mismatch', 'expired_without_invocation', 'download_failed', 'engine_unavailable', 'authorization_not_granted', 'no_invocation_proven']
            : ['crash_after_marker', 'engine_timeout', 'engine_error_after_invocation', 'spooler_job_unattributed', 'spooler_job_disappeared', 'printer_error', 'authorization_uncertain', 'other_uncertain'];
        $data = $this->protocol->validate($request, [
            'state' => ['required', Rule::in(['spool_submitted', 'spooler_reported_printed', 'failed_before_submission', 'ambiguous'])],
            'reason' => [$spool ? 'prohibited' : 'required', Rule::in($reasons)],
            'evidence' => [$spool ? 'required' : 'nullable', 'array:spooler_job_id,spooler_status,engine_exit_code'],
            'evidence.spooler_job_id' => [$spool ? 'required' : 'nullable', 'integer', 'min:1'],
            'evidence.spooler_status' => [$spool ? 'required' : 'nullable', 'integer', 'min:0', 'max:4294967295'],
            'evidence.engine_exit_code' => ['nullable', 'integer'],
        ]);
        if (isset($data['evidence']['spooler_job_id'])) {
            $data['evidence']['spooler_job_id'] = (int) $data['evidence']['spooler_job_id'];
        }

        return $this->reply(...$this->protocol->idempotent($request, 'events/'.$attempt_id, fn (stdClass $device): array => $this->protocol->event($device, $attempt_id, $data)));
    }
}

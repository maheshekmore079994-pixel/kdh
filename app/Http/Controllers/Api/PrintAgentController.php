<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PrintAttempt;
use App\Models\PrintDevice;
use App\Models\PrintIdempotencyKey;
use App\Services\PrintAgent\PrintAgentException;
use App\Services\PrintAgent\PrintAgentService;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * /api/print-agent/v1 — exactly the operations in docs/print-agent-v1.openapi.json.
 * Mutating calls are idempotent per device + endpoint + Idempotency-Key; same key with a different body is 409.
 */
class PrintAgentController extends Controller
{
    private const MODES = ['bw', 'colour'];

    public function __construct(private PrintAgentService $agent) {}

    public function enroll(Request $request): JsonResponse
    {
        $body = $this->body($request, [
            'pairing_code' => ['required', 'string', 'min:16', 'max:128'],
            'agent_version' => ['required', 'string', 'min:1', 'max:32'],
        ]);
        $result = $this->agent->enrol($body['pairing_code'], $body['agent_version']);

        return $this->json(['device_id' => $result['device']->id, 'device_token' => $result['token'], 'automatic_enabled' => false], 201);
    }

    public function heartbeat(Request $request): JsonResponse
    {
        $body = $this->body($request, [
            'agent_version' => ['required', 'string', 'min:1', 'max:32'],
            'local_state' => ['required', 'string', Rule::in(['paused', 'blocked', 'ready', 'busy'])],
            'ready_modes' => ['present', 'array', 'max:2'],
            'ready_modes.*' => ['string', Rule::in(self::MODES), 'distinct'],
        ]);

        return $this->json($this->agent->heartbeat($this->device($request), $body['agent_version'], $body['local_state'], array_values($body['ready_modes'])));
    }

    public function claims(Request $request): Response
    {
        $body = $this->body($request, [
            'ready_modes' => ['required', 'array', 'min:1', 'max:2'],
            'ready_modes.*' => ['string', Rule::in(self::MODES), 'distinct'],
        ]);
        $device = $this->device($request);

        return $this->idempotent($request, $device, 'claims', function () use ($device, $body): array {
            $attempt = $this->agent->claim($device, array_values($body['ready_modes']));

            return $attempt === null ? [204, null] : [200, $this->agent->attemptPayload($attempt)];
        });
    }

    public function show(Request $request, string $attempt): JsonResponse
    {
        return $this->json($this->agent->attemptPayload($this->agent->attemptFor($this->device($request), $attempt)));
    }

    public function content(Request $request, string $attempt): BinaryFileResponse
    {
        $path = $this->agent->contentPath($this->agent->attemptFor($this->device($request), $attempt));

        return response()->file($path, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline; filename="artifact.pdf"',
        ]);
    }

    public function begin(Request $request, string $attempt): Response
    {
        $body = $this->body($request, ['sha256' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/']]);
        $device = $this->device($request);
        $found = $this->agent->attemptFor($device, $attempt);

        return $this->idempotent($request, $device, 'begin/'.$found->id, function () use ($device, $found, $body): array {
            $authorized = $this->agent->begin($device, $found, $body['sha256']);

            return [200, ['attempt_id' => $authorized->id, 'state' => $authorized->state, 'start_before' => $authorized->start_before?->toRfc3339String()]];
        });
    }

    public function events(Request $request, string $attempt): Response
    {
        $device = $this->device($request);
        $found = $this->agent->attemptFor($device, $attempt);
        $event = $this->event($request);

        return $this->idempotent($request, $device, 'events/'.$found->id, function () use ($device, $found, $event): array {
            $updated = $this->agent->recordEvent($device, $found, $event);

            return [200, ['attempt_id' => $updated->id, 'state' => $updated->state]];
        });
    }

    // ---------------------------------------------------------------- helpers

    private function device(Request $request): PrintDevice
    {
        $device = $request->attributes->get('print_device');
        if (! $device instanceof PrintDevice) {
            throw PrintAgentException::unauthenticated();
        }

        return $device;
    }

    /**
     * Strict JSON body: additionalProperties are rejected like the schema says.
     *
     * @param  array<string, list<mixed>>  $rules
     * @return array<string, mixed>
     */
    private function body(Request $request, array $rules): array
    {
        $raw = $request->getContent();
        if (trim($raw) === '') {
            throw PrintAgentException::invalid('empty body');
        }
        $data = json_decode($raw, true);
        if (! is_array($data)) {
            throw PrintAgentException::validation('body must be a JSON object');
        }
        $top = array_filter(array_keys($rules), fn (string $k): bool => ! str_contains($k, '.'));
        if ($extra = array_diff(array_keys($data), $top)) {
            throw PrintAgentException::validation('unexpected field: '.implode(', ', array_map('strval', $extra)));
        }
        $validator = Validator::make($data, $rules);
        if ($validator->fails()) {
            throw PrintAgentException::validation((string) $validator->errors()->first());
        }

        return $validator->validated();
    }

    /** @return array{state: string, reason?: string|null, evidence?: array<string, int|null>|null} */
    private function event(Request $request): array
    {
        $data = $this->body($request, [
            'state' => ['required', 'string', Rule::in(['spool_submitted', 'spooler_reported_printed', 'failed_before_submission', 'ambiguous'])],
            'reason' => ['sometimes', 'string', 'max:40'],
            'evidence' => ['sometimes', 'nullable', 'array:spooler_job_id,spooler_status,engine_exit_code'],
            'evidence.spooler_job_id' => ['nullable', 'integer', 'min:1'],
            'evidence.spooler_status' => ['nullable', 'integer', 'min:0'],
            'evidence.engine_exit_code' => ['nullable', 'integer'],
        ]);
        $state = $data['state'];
        $evidence = $data['evidence'] ?? null;
        if (in_array($state, ['spool_submitted', 'spooler_reported_printed'], true)) {
            if (array_key_exists('reason', $data) || ! is_array($evidence) || ! isset($evidence['spooler_job_id'], $evidence['spooler_status'])) {
                throw PrintAgentException::validation('spooler events need spooler_job_id and spooler_status and no reason');
            }
        } elseif ($state === 'failed_before_submission') {
            if (! in_array($data['reason'] ?? null, PrintAttempt::FAILURE_REASONS, true)) {
                throw PrintAgentException::validation('invalid failure reason');
            }
        } elseif (! in_array($data['reason'] ?? null, PrintAttempt::AMBIGUOUS_REASONS, true)) {
            throw PrintAgentException::validation('invalid ambiguous reason');
        }

        return ['state' => $state, 'reason' => $data['reason'] ?? null, 'evidence' => $evidence];
    }

    /**
     * @param  Closure(): array{0: int, 1: array<string, mixed>|null}  $handler
     */
    private function idempotent(Request $request, PrintDevice $device, string $endpoint, Closure $handler): Response
    {
        $key = (string) $request->header('Idempotency-Key', '');
        if (! Str::isUuid($key)) {
            throw PrintAgentException::invalid('Idempotency-Key must be a UUID');
        }
        $bodyHash = hash('sha256', $request->getContent());
        $find = fn () => PrintIdempotencyKey::query()->where('print_device_id', $device->id)->where('endpoint', $endpoint)->where('key', strtolower($key))->first();

        if ($record = $find()) {
            return $this->replay($record, $bodyHash);
        }

        try {
            return DB::transaction(function () use ($handler, $device, $endpoint, $key, $bodyHash): Response {
                [$status, $payload] = $handler();
                $json = $payload === null ? null : (string) json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
                PrintIdempotencyKey::query()->create([
                    'print_device_id' => $device->id,
                    'endpoint' => $endpoint,
                    'key' => strtolower($key),
                    'body_hash' => $bodyHash,
                    'status' => $status,
                    'response' => $json,
                    'created_at' => now(),
                ]);

                return $this->raw($status, $json);
            });
        } catch (UniqueConstraintViolationException $e) {
            // The same request arrived twice at once; the first writer wins and the second replays it.
            if ($record = $find()) {
                return $this->replay($record, $bodyHash);
            }

            throw $e;
        }
    }

    private function replay(PrintIdempotencyKey $record, string $bodyHash): Response
    {
        if (! hash_equals($record->body_hash, $bodyHash)) {
            throw PrintAgentException::conflict('Idempotency-Key reused with a different payload', 'idempotency_conflict');
        }

        return $this->raw($record->status, $record->response);
    }

    private function raw(int $status, ?string $json): Response
    {
        if ($status === 204 || $json === null) {
            return response()->noContent()->header('Cache-Control', 'no-store');
        }

        return response($json, $status, ['Content-Type' => 'application/json', 'Cache-Control' => 'no-store']);
    }

    /** @param  array<string, mixed>  $payload */
    private function json(array $payload, int $status = 200): JsonResponse
    {
        return response()->json($payload, $status, [], JSON_UNESCAPED_SLASHES)->header('Cache-Control', 'no-store');
    }
}

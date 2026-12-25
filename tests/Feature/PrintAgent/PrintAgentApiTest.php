<?php

namespace Tests\Feature\PrintAgent;

use App\Livewire\Configuration\ScanPrint as ScanPrintSettings;
use App\Livewire\ScanPrint\Queue;
use App\Models\AuditLog;
use App\Models\PrintAttempt;
use App\Models\PrintAttemptEvent;
use App\Models\PrintDevice;
use App\Models\PrintPairingCode;
use App\Models\ScanPrintOrder;
use App\Models\ScanPrintPart;
use App\Models\User;
use App\Services\PrintAgent\PrintAgentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Server side of docs/print-agent-v1.openapi.json: pairing, scoped credentials, idempotent claims, serial dispatch,
 * download gating, begin/evidence state machine, operator resolution and manual/automatic exclusion.
 */
class PrintAgentApiTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/print-agent/v1';

    private const PDF = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 595.276 841.89]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        $this->admin = User::factory()->admin()->create();
    }

    // ------------------------------------------------------------ enrolment

    public function test_pairing_code_is_single_use_short_lived_and_only_for_settings_users(): void
    {
        Livewire::actingAs(User::factory()->operator(['jobs'])->create())->test(ScanPrintSettings::class)->assertForbidden();

        $component = Livewire::actingAs($this->admin)->test(ScanPrintSettings::class)
            ->set('newDeviceName', 'Counter PC')->call('pairDevice')->assertHasNoErrors();
        $code = $component->get('pairingCode');
        $this->assertMatchesRegularExpression('/^KDH-[A-Z2-9]{4}-[A-Z2-9]{4}-[A-Z2-9]{4}-[A-Z2-9]{4}$/', $code);
        $this->assertStringContainsString("\$env:KDH_PAIRING_CODE = '{$code}'; irm ", $component->instance()->pairingCommand());
        $this->assertStringContainsString('/scan-print/agent/setup.ps1 | iex', $component->instance()->pairingCommand());
        // Only the hash is stored, never the code.
        $this->assertSame(1, PrintPairingCode::query()->count());
        $this->assertSame(hash('sha256', $code), PrintPairingCode::query()->first()->code_hash);
        $this->assertFalse(AuditLog::query()->get()->contains(fn (AuditLog $log) => str_contains((string) json_encode($log->new_values), $code)));

        $this->postJson(self::BASE.'/enroll', ['pairing_code' => 'KDH-NOPE-NOPE-NOPE-NOPE', 'agent_version' => '0.2.0'])
            ->assertStatus(403)->assertJsonPath('code', 'forbidden');
        $this->postJson(self::BASE.'/enroll', ['pairing_code' => $code, 'agent_version' => '0.2.0', 'extra' => 1])
            ->assertStatus(422)->assertJsonPath('code', 'validation_failed');

        $first = $this->postJson(self::BASE.'/enroll', ['pairing_code' => $code, 'agent_version' => '0.2.0'])->assertCreated();
        $first->assertJsonPath('automatic_enabled', false);
        $this->assertStringContainsString('no-store', (string) $first->headers->get('Cache-Control'));
        $token = $first->json('device_token');
        $this->assertGreaterThanOrEqual(32, strlen($token));
        $device = PrintDevice::query()->findOrFail($first->json('device_id'));
        $this->assertSame('Counter PC', $device->name);
        $this->assertSame(hash('sha256', $token), $device->token_hash);
        $this->assertFalse($device->automatic_enabled);

        // Second use of the same code is refused; a fresh code cancels any pending one once expired.
        $this->postJson(self::BASE.'/enroll', ['pairing_code' => $code, 'agent_version' => '0.2.0'])->assertStatus(409);
        $component->call('pairDevice');
        $stale = $component->get('pairingCode');
        $this->travel(21)->minutes();
        $this->postJson(self::BASE.'/enroll', ['pairing_code' => $stale, 'agent_version' => '0.2.0'])->assertStatus(410)->assertJsonPath('code', 'expired');
    }

    public function test_credential_is_required_scoped_and_revocable(): void
    {
        $this->postJson(self::BASE.'/heartbeat', $this->heartbeatBody())->assertStatus(401)->assertJsonPath('code', 'unauthenticated');
        $this->withToken('not-a-real-token-at-all-0123456789')->postJson(self::BASE.'/heartbeat', $this->heartbeatBody())->assertStatus(401);

        [$device, $token] = $this->enrol();
        $this->withToken($token)->postJson(self::BASE.'/heartbeat', $this->heartbeatBody())->assertOk()
            ->assertJsonPath('automatic_enabled', false)->assertJsonPath('active_attempt_id', null)->assertJsonPath('poll_after_seconds', 30);
        $device->refresh();
        $this->assertSame('ready', $device->last_local_state);
        $this->assertSame(['bw'], $device->readyModes());
        $this->assertTrue($device->isOnline());

        app(PrintAgentService::class)->revoke($device, $this->admin, 'PC replaced');
        $this->withToken($token)->postJson(self::BASE.'/heartbeat', $this->heartbeatBody())->assertStatus(403)->assertJsonPath('code', 'forbidden');
    }

    // --------------------------------------------------------------- claims

    public function test_claim_needs_automatic_mode_payment_artifact_and_matching_ready_mode(): void
    {
        [$device, $token] = $this->enrol();
        $order = $this->order(paid: true, parts: [['colour' => 'bw']]);

        // Automatic printing off: nothing is handed out, replay of the same key is the same answer.
        $key = (string) Str::uuid();
        $this->claim($token, ['bw'], $key)->assertNoContent();
        $this->enable($device);
        $this->claim($token, ['bw'], $key)->assertNoContent();
        $this->claim($token, ['colour'], $key)->assertStatus(409)->assertJsonPath('code', 'idempotency_conflict');

        // Wrong mode: colour-only device never gets a B&W document.
        $this->claim($token, ['colour'])->assertNoContent();

        // Unpaid, expired and legacy (no artifact) orders are never eligible.
        $this->order(paid: false, parts: [['colour' => 'bw']]);
        $expired = $this->order(paid: true, parts: [['colour' => 'bw']]);
        $expired->update(['expires_at' => now()->subMinute()]);
        ScanPrintOrder::query()->create($this->orderAttributes(true) + ['colour' => 'bw', 'path' => 'scan-print/legacy.pdf']);

        $claim = $this->claim($token, ['bw'])->assertOk();
        $claim->assertJsonPath('attempt_id', fn ($id) => Str::isUuid($id))
            ->assertJsonPath('state', 'claimed')
            ->assertJsonPath('artifact.order_id', $order->id)
            ->assertJsonPath('artifact.mode', 'bw')
            ->assertJsonPath('artifact.paper', 'A4')
            ->assertJsonPath('artifact.sides', 'simplex')
            ->assertJsonPath('artifact.fit', 'fit')
            ->assertJsonPath('artifact.sha256', hash('sha256', self::PDF))
            ->assertJsonPath('artifact.byte_length', strlen(self::PDF))
            ->assertJsonPath('start_before', null);
        $this->assertSame(['artifact_id', 'order_id', 'position', 'sha256', 'byte_length', 'page_count', 'copies', 'mode', 'paper', 'orientation', 'sides', 'fit', 'expires_at'], array_keys($claim->json('artifact')));

        $part = $order->parts()->firstOrFail();
        $order->refresh();
        $this->assertSame('printing', $part->print_status);
        $this->assertSame($claim->json('attempt_id'), $part->print_attempt_id);
        $this->assertNull($part->printing_by);
        $this->assertSame('printing', $order->print_status);
        $this->assertSame(1, $order->print_attempts);

        // One active attempt per device.
        $this->claim($token, ['bw'])->assertStatus(409)->assertJsonPath('code', 'device_busy');
        $this->withToken($token)->postJson(self::BASE.'/heartbeat', $this->heartbeatBody())->assertOk()->assertJsonPath('active_attempt_id', $claim->json('attempt_id'));
    }

    public function test_documents_of_one_order_print_in_sequence_and_manual_claims_exclude_the_agent(): void
    {
        [$device, $token] = $this->enrol();
        $this->enable($device, ['bw', 'colour']);
        $order = $this->order(paid: true, parts: [['colour' => 'colour'], ['colour' => 'bw']]);
        [$first, $second] = $order->parts()->get()->all();

        // Device ready for B&W only: document 2 must wait for document 1 (colour).
        $this->claim($token, ['bw'])->assertNoContent();

        // Operator prints document 1 by hand: the agent cannot touch it, and manual start is blocked once the agent holds a part.
        $operator = User::factory()->operator(['jobs'])->create();
        Livewire::actingAs($operator)->test(Queue::class)->call('act', $order->id, 'start', $first->id)->assertHasNoErrors();
        $this->claim($token, ['bw', 'colour'])->assertNoContent();
        Livewire::actingAs($operator)->test(Queue::class)->call('act', $order->id, 'complete', $first->id)->assertHasNoErrors();

        $claim = $this->claim($token, ['bw', 'colour'])->assertOk();
        $this->assertSame($second->artifact_id, $claim->json('artifact.artifact_id'));
        $this->assertSame(2, $claim->json('artifact.position'));
        Livewire::actingAs($operator)->test(Queue::class)->call('act', $order->id, 'start', $second->id);
        $second->refresh();
        $this->assertSame($claim->json('attempt_id'), $second->print_attempt_id);
        $this->assertNull($second->printing_by);
        $this->assertSame(1, $second->print_attempts);
    }

    // -------------------------------------------------- content / begin / events

    public function test_content_is_served_only_to_the_owning_device_while_downloadable(): void
    {
        [$device, $token] = $this->enrol();
        $this->enable($device);
        $this->order(paid: true, parts: [['colour' => 'bw']]);
        $attemptId = $this->claim($token, ['bw'])->assertOk()->json('attempt_id');

        [, $otherToken] = $this->enrol('Other PC');
        $this->withToken($otherToken)->get(self::BASE."/attempts/{$attemptId}")->assertStatus(404)->assertJsonPath('code', 'not_found');
        $this->withToken($otherToken)->get(self::BASE."/attempts/{$attemptId}/content")->assertStatus(404);

        $content = $this->withToken($token)->get(self::BASE."/attempts/{$attemptId}/content")->assertOk();
        $this->assertSame('application/pdf', $content->headers->get('Content-Type'));
        $this->assertSame((string) strlen(self::PDF), $content->headers->get('Content-Length'));
        $this->assertStringContainsString('no-store', (string) $content->headers->get('Cache-Control'));
        $this->assertSame(self::PDF, $content->getFile()->getContent());

        // Once the device says it could not start, the bytes are gone for it.
        $this->event($token, $attemptId, ['state' => 'failed_before_submission', 'reason' => 'printer_not_ready'])->assertOk()->assertJsonPath('state', 'failed_before_submission');
        $this->withToken($token)->get(self::BASE."/attempts/{$attemptId}/content")->assertStatus(409);
    }

    public function test_begin_authorises_once_checks_digest_and_expiry_and_replays_by_key(): void
    {
        [$device, $token] = $this->enrol();
        $this->enable($device);
        $order = $this->order(paid: true, parts: [['colour' => 'bw']]);
        $attemptId = $this->claim($token, ['bw'])->assertOk()->json('attempt_id');
        $sha = hash('sha256', self::PDF);

        $this->begin($token, $attemptId, str_repeat('0', 64))->assertStatus(422)->assertJsonPath('code', 'validation_failed');
        $this->flushHeaders()->withToken($token)->postJson(self::BASE."/attempts/{$attemptId}/begin", ['sha256' => $sha])->assertStatus(400)->assertJsonPath('code', 'invalid_request');

        $key = (string) Str::uuid();
        $begin = $this->begin($token, $attemptId, $sha, $key)->assertOk()->assertJsonPath('state', 'submission_authorized');
        $startBefore = $begin->json('start_before');
        $this->assertNotNull($startBefore);
        $this->assertLessThanOrEqual(now()->addSeconds(181)->timestamp, strtotime($startBefore));

        // Same key replays the original authorisation; a new key is a conflict (no second authorisation).
        $this->begin($token, $attemptId, $sha, $key)->assertOk()->assertJsonPath('start_before', $startBefore);
        $this->begin($token, $attemptId, $sha)->assertStatus(409)->assertJsonPath('code', 'conflict');
        $this->withToken($token)->get(self::BASE."/attempts/{$attemptId}")->assertOk()->assertJsonPath('state', 'submission_authorized');

        // Expired artifact cannot be begun.
        $this->event($token, $attemptId, ['state' => 'failed_before_submission', 'reason' => 'no_invocation_proven'])->assertOk();
        $this->requeueFailedPart($order);
        $second = $this->claim($token, ['bw'])->assertOk()->json('attempt_id');
        $order->update(['expires_at' => now()->subSecond()]);
        $this->begin($token, $second, $sha)->assertStatus(410)->assertJsonPath('code', 'expired');
    }

    public function test_spooler_evidence_completes_the_document_and_the_order(): void
    {
        [$device, $token] = $this->enrol();
        $this->enable($device);
        $order = $this->order(paid: true, parts: [['colour' => 'bw'], ['colour' => 'bw']]);
        $sha = hash('sha256', self::PDF);

        $first = $this->claim($token, ['bw'])->assertOk()->json('attempt_id');
        $this->begin($token, $first, $sha)->assertOk();
        // Evidence shape is enforced: spooler events need job id and status and no reason.
        $this->event($token, $first, ['state' => 'spool_submitted', 'evidence' => ['spooler_job_id' => null, 'spooler_status' => 0]])->assertStatus(422);
        $this->event($token, $first, ['state' => 'spool_submitted', 'reason' => 'x', 'evidence' => ['spooler_job_id' => 7, 'spooler_status' => 0]])->assertStatus(422);
        $key = (string) Str::uuid();
        $this->event($token, $first, ['state' => 'spool_submitted', 'evidence' => ['spooler_job_id' => 7, 'spooler_status' => 0, 'engine_exit_code' => 0]], $key)->assertOk()->assertJsonPath('state', 'spool_submitted');
        $this->event($token, $first, ['state' => 'spool_submitted', 'evidence' => ['spooler_job_id' => 7, 'spooler_status' => 0, 'engine_exit_code' => 0]], $key)->assertOk();
        $this->event($token, $first, ['state' => 'spooler_reported_printed', 'evidence' => ['spooler_job_id' => 7, 'spooler_status' => 128, 'engine_exit_code' => 0]])->assertOk()->assertJsonPath('state', 'spooler_reported_printed');
        // Terminal: late events are refused, not applied.
        $this->event($token, $first, ['state' => 'ambiguous', 'reason' => 'printer_error'])->assertStatus(409);

        $order->refresh();
        [$p1, $p2] = $order->parts()->get()->all();
        $this->assertSame('completed', $p1->print_status);
        $this->assertNull($p1->print_attempt_id);
        $this->assertSame('queued', $p2->print_status);
        $this->assertSame('queued', $order->print_status);
        $this->assertSame(7, PrintAttempt::query()->findOrFail($first)->spooler_job_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'scan-print.auto_printed', 'auditable_id' => $order->id]);

        $second = $this->claim($token, ['bw'])->assertOk()->json('attempt_id');
        $this->assertSame(2, PrintAttempt::query()->findOrFail($second)->part->position);
        $this->begin($token, $second, $sha)->assertOk();
        $this->event($token, $second, ['state' => 'spooler_reported_printed', 'evidence' => ['spooler_job_id' => 8, 'spooler_status' => 128]])->assertOk();
        $order->refresh();
        $this->assertSame('completed', $order->print_status);
        $this->assertSame(2, PrintAttempt::query()->where('scan_print_order_id', $order->id)->count());
        $this->assertSame(4, PrintAttemptEvent::query()->where('print_attempt_id', $first)->count()); // claimed, authorized (server), submitted, printed (device)
    }

    public function test_failure_before_submission_hands_the_document_to_the_operator(): void
    {
        [$device, $token] = $this->enrol();
        $this->enable($device);
        $order = $this->order(paid: true, parts: [['colour' => 'bw']]);
        $attemptId = $this->claim($token, ['bw'])->assertOk()->json('attempt_id');

        $this->event($token, $attemptId, ['state' => 'failed_before_submission', 'reason' => 'made_up'])->assertStatus(422);
        $this->event($token, $attemptId, ['state' => 'failed_before_submission', 'reason' => 'printer_not_ready'])->assertOk();
        $part = $order->parts()->firstOrFail();
        $order->refresh();
        $this->assertSame('failed', $part->print_status);
        $this->assertNull($part->print_attempt_id);
        $this->assertSame('failed', $order->print_status);
        $this->assertSame('printer_not_ready', $part->latestAttempt?->reason);

        // Queue shows the reason and lets the operator send it back to the printer; nothing is charged again.
        $operator = User::factory()->operator(['jobs'])->create();
        Livewire::actingAs($operator)->test(Queue::class)->set('tab', 'to_print')
            ->assertSee('Automatic print failed')->assertSee('printer not ready')->assertSee('Send to printer again')
            ->call('requeue', $part->id)->assertHasNoErrors();
        $part->refresh();
        $order->refresh();
        $this->assertSame('queued', $part->print_status);
        $this->assertSame('queued', $order->print_status);
        $this->assertSame('paid', $order->payment_status);
        $next = $this->claim($token, ['bw'])->assertOk()->json('attempt_id');
        $this->assertNotSame($attemptId, $next);
    }

    public function test_ambiguous_outcome_is_settled_only_by_an_operator(): void
    {
        [$device, $token] = $this->enrol();
        $this->enable($device);
        $order = $this->order(paid: true, parts: [['colour' => 'bw']]);
        $sha = hash('sha256', self::PDF);
        $attemptId = $this->claim($token, ['bw'])->assertOk()->json('attempt_id');
        $this->begin($token, $attemptId, $sha)->assertOk();
        $this->event($token, $attemptId, ['state' => 'ambiguous', 'reason' => 'spooler_job_disappeared', 'evidence' => ['spooler_job_id' => 9, 'spooler_status' => 0, 'engine_exit_code' => 0]])->assertOk()->assertJsonPath('state', 'ambiguous');

        // Device stays busy (no silent reprint) and the queue asks the operator to look at the printer.
        $this->claim($token, ['bw'])->assertStatus(409)->assertJsonPath('code', 'device_busy');
        $operator = User::factory()->operator(['jobs'])->create();
        $queue = Livewire::actingAs($operator)->test(Queue::class)->set('tab', 'to_print')
            ->assertSee('Outcome unknown')->assertSee('It printed')->assertSee('Print again');

        $queue->call('resolveAttempt', $attemptId, 'retry')->assertHasNoErrors();
        $attempt = PrintAttempt::query()->findOrFail($attemptId);
        $this->assertSame('operator_resolved_retry', $attempt->state);
        $this->assertSame($operator->id, $attempt->resolved_by);
        $order->refresh();
        $this->assertSame('queued', $order->print_status);
        $this->assertSame('queued', $order->parts()->firstOrFail()->print_status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'scan-print.attempt_resolved', 'user_id' => $operator->id]);

        // Retry is a new attempt; resolving "completed" finishes the order.
        $again = $this->claim($token, ['bw'])->assertOk()->json('attempt_id');
        $this->assertNotSame($attemptId, $again);
        $this->begin($token, $again, $sha)->assertOk();
        $this->event($token, $again, ['state' => 'spool_submitted', 'evidence' => ['spooler_job_id' => 10, 'spooler_status' => 0]])->assertOk();
        Livewire::actingAs($operator)->test(Queue::class)->call('resolveAttempt', $again, 'completed')->assertHasNoErrors();
        $order->refresh();
        $this->assertSame('completed', $order->print_status);
        $this->assertSame('operator_resolved_completed', PrintAttempt::query()->findOrFail($again)->state);

        // Devices can never resolve: a late device event on a settled attempt is a conflict.
        $this->event($token, $again, ['state' => 'spooler_reported_printed', 'evidence' => ['spooler_job_id' => 10, 'spooler_status' => 128]])->assertStatus(409);
        // Operators without the Jobs permission cannot resolve either.
        Livewire::actingAs(User::factory()->operator(['billing'])->create())->test(Queue::class)->assertForbidden();
    }

    public function test_stale_claims_are_released_and_revocation_frees_unstarted_work(): void
    {
        [$device, $token] = $this->enrol();
        $this->enable($device);
        $order = $this->order(paid: true, parts: [['colour' => 'bw']]);
        $attemptId = $this->claim($token, ['bw'])->assertOk()->json('attempt_id');

        $this->artisan('scan-print:prune')->assertSuccessful();
        $this->assertSame('claimed', PrintAttempt::query()->findOrFail($attemptId)->state);

        $this->travel(11)->minutes();
        $this->artisan('scan-print:prune')->assertSuccessful();
        $attempt = PrintAttempt::query()->findOrFail($attemptId);
        $this->assertSame('failed_before_submission', $attempt->state);
        $this->assertSame('expired_without_invocation', $attempt->reason);
        $order->refresh();
        $this->assertSame('queued', $order->print_status);
        $this->assertSame('queued', $order->parts()->firstOrFail()->print_status);
        // The late begin from the dead agent is refused.
        $this->begin($token, $attemptId, hash('sha256', self::PDF))->assertStatus(409);

        // Revoking a device with a fresh claim hands the document back; an authorised one is kept for the operator.
        $second = $this->claim($token, ['bw'])->assertOk()->json('attempt_id');
        app(PrintAgentService::class)->revoke($device, $this->admin, 'lost laptop');
        $this->assertSame('failed_before_submission', PrintAttempt::query()->findOrFail($second)->state);
        $this->assertSame('queued', $order->parts()->firstOrFail()->fresh()->print_status);
    }

    public function test_admin_toggles_automatic_printing_only_for_devices_with_a_tested_printer(): void
    {
        [$device, $token] = $this->enrol();
        $settings = Livewire::actingAs($this->admin)->test(ScanPrintSettings::class)->assertSee('Automatic printing OFF');
        $settings->call('toggleAutomatic', $device->id);
        $this->assertFalse($device->fresh()->automatic_enabled);

        $this->withToken($token)->postJson(self::BASE.'/heartbeat', $this->heartbeatBody(['bw']))->assertOk();
        $settings->call('toggleAutomatic', $device->id);
        $this->assertTrue($device->fresh()->automatic_enabled);
        $this->assertDatabaseHas('audit_logs', ['action' => 'print-agent.automatic_enabled', 'user_id' => $this->admin->id]);

        $settings->call('startRevoke', $device->id)->set('revokeReason', 'PC replaced')->call('confirmRevoke')->assertHasNoErrors();
        $device->refresh();
        $this->assertNotNull($device->revoked_at);
        $this->assertFalse($device->automatic_enabled);
        $this->assertSame('PC replaced', $device->revoke_reason);
        Livewire::actingAs(User::factory()->operator(['jobs'])->create())->test(Queue::class)->assertDontSee('Shop printer');
    }

    public function test_audit_log_subject_column_accepts_ulid_keys(): void
    {
        // Print devices and attempts use UUID string keys; MySQL truncates them in an integer column (production incident
        // 2026-12-25), SQLite does not complain, so the column type itself is asserted.
        $this->assertSame('varchar', Schema::getColumnType('audit_logs', 'auditable_id'));

        $code = app(PrintAgentService::class)->issuePairingCode($this->admin, 'KDH-Counter-Test')['code'];
        $deviceId = $this->postJson(self::BASE.'/enroll', ['pairing_code' => $code, 'agent_version' => '0.3.0'])->assertCreated()->json('device_id');
        $this->assertSame(36, strlen((string) $deviceId));
        $this->assertDatabaseHas('audit_logs', ['action' => 'print-agent.device_enrolled', 'auditable_id' => $deviceId]);
    }

    public function test_setup_script_and_manifest_are_public_and_secret_free(): void
    {
        $script = $this->get('/scan-print/agent/setup.ps1')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=utf-8');
        $body = $script->getContent();
        $this->assertStringContainsString('KDH_PAIRING_CODE', $body);
        $this->assertStringContainsString(url('/scan-print/agent/package'), $body);
        $this->assertStringContainsString((string) config('print-agent.sumatra.zip_sha256'), $body);
        $this->assertStringContainsString((string) config('print-agent.sumatra.exe_sha256'), $body);
        $this->assertStringContainsString("-ArgumentList @('setup', '--server', \$Server, '--code', \$Code", $body);
        $this->assertStringContainsString((string) config('print-agent.webview2_bootstrapper'), $body);
        $this->assertStringContainsString("'KDH Desktop.lnk'", $body);
        // Shop PCs run with the Restricted execution policy: script files must be run via a per-process bypass.
        $this->assertStringContainsString('-ExecutionPolicy Bypass -File $installer', $body);
        $this->assertStringNotContainsString('& $installer', $body);
        // The Windows Desktop runtime alone has no host: both runtimes are installed and the host is checked for.
        $this->assertStringContainsString("@('dotnet', 'windowsdesktop')", $body);
        $this->assertStringContainsString("-ArgumentList '--list-runtimes'", $body);
        $this->assertStringContainsString('$env:DOTNET_ROOT = $RuntimeDir', $body);
        $this->assertStringNotContainsString('rzp_', $body);
        $this->assertStringNotContainsString('{{', $body);

        config(['print-agent.package' => storage_path('framework/testing/missing-package.zip')]);
        $this->get('/scan-print/agent/manifest')->assertOk()->assertJsonPath('available', false);
        $this->get('/scan-print/agent/package')->assertNotFound();
    }

    // -------------------------------------------------------------- helpers

    /** @return array{0: PrintDevice, 1: string} */
    private function enrol(string $name = 'Shop PC'): array
    {
        $code = app(PrintAgentService::class)->issuePairingCode($this->admin, $name)['code'];
        $response = $this->postJson(self::BASE.'/enroll', ['pairing_code' => $code, 'agent_version' => '0.2.0'])->assertCreated();

        return [PrintDevice::query()->findOrFail($response->json('device_id')), (string) $response->json('device_token')];
    }

    /** @param  list<string>  $modes */
    private function enable(PrintDevice $device, array $modes = ['bw']): void
    {
        $device->update(['last_ready_modes' => $modes, 'last_heartbeat_at' => now()]);
        app(PrintAgentService::class)->setAutomatic($device, true, $this->admin);
    }

    /** @param  list<string>  $ready */
    private function heartbeatBody(array $ready = ['bw']): array
    {
        return ['agent_version' => '0.2.0', 'local_state' => 'ready', 'ready_modes' => $ready];
    }

    /** @param  list<string>  $modes */
    private function claim(string $token, array $modes, ?string $key = null): TestResponse
    {
        return $this->flushHeaders()->withToken($token)->withHeader('Idempotency-Key', $key ?? (string) Str::uuid())
            ->postJson(self::BASE.'/claims', ['ready_modes' => $modes]);
    }

    private function begin(string $token, string $attemptId, string $sha, ?string $key = null): TestResponse
    {
        return $this->flushHeaders()->withToken($token)->withHeader('Idempotency-Key', $key ?? (string) Str::uuid())
            ->postJson(self::BASE."/attempts/{$attemptId}/begin", ['sha256' => $sha]);
    }

    /** @param  array<string, mixed>  $event */
    private function event(string $token, string $attemptId, array $event, ?string $key = null): TestResponse
    {
        return $this->flushHeaders()->withToken($token)->withHeader('Idempotency-Key', $key ?? (string) Str::uuid())
            ->postJson(self::BASE."/attempts/{$attemptId}/events", $event);
    }

    /** @return array<string, mixed> */
    private function orderAttributes(bool $paid): array
    {
        return [
            'public_token' => (string) Str::uuid(),
            'mime' => 'application/pdf',
            'pages' => 1,
            'first_page' => 1,
            'last_page' => 1,
            'copies' => 1,
            'colour' => 'mixed',
            'unit_paise' => 0,
            'amount_paise' => 500,
            'payment_method' => 'online',
            'payment_status' => $paid ? 'paid' : 'pending',
            'paid_at' => $paid ? now() : null,
            'expires_at' => now()->addHours(24),
        ];
    }

    /** @param  list<array{colour: string}>  $parts */
    private function order(bool $paid, array $parts): ScanPrintOrder
    {
        $order = ScanPrintOrder::query()->create($this->orderAttributes($paid) + ['path' => null]);
        foreach (array_values($parts) as $index => $spec) {
            $path = 'scan-print/drafts/'.Str::uuid().'.pdf';
            Storage::disk('private')->put($path, self::PDF);
            $order->parts()->create([
                'position' => $index + 1,
                'artifact_id' => (string) Str::uuid(),
                'byte_length' => strlen(self::PDF),
                'orientation' => 'portrait',
                'path' => $path,
                'sha256' => hash('sha256', self::PDF),
                'pages' => 1,
                'copies' => 1,
                'colour' => $spec['colour'],
                'unit_paise' => 500,
            ]);
        }
        $order->update(['path' => $order->parts()->first()?->path]);

        return $order->fresh();
    }

    private function requeueFailedPart(ScanPrintOrder $order): void
    {
        $part = ScanPrintPart::query()->where('scan_print_order_id', $order->id)->where('print_status', 'failed')->firstOrFail();
        app(PrintAgentService::class)->requeue($part, $this->admin);
    }
}

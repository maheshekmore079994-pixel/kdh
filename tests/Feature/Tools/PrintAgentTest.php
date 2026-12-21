<?php

namespace Tests\Feature\Tools;

use App\Enums\Permission;
use App\Models\ScanPrintOrder;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PrintAgentTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/print-agent/v1';

    protected function setUp(): void
    {
        parent::setUp();
        config(['scan-print.enabled' => true, 'print-agent.api_enabled' => true, 'print-agent.prepare_artifacts' => true, 'print-agent.auto_release' => true]);
        Storage::fake('private');
        $category = ServiceCategory::factory()->create(['slug' => 'xerox-printing']);
        Service::factory()->create(['service_category_id' => $category->id, 'code' => 'KDH-RC-004', 'name' => 'Black & white printing', 'unit' => 'page', 'default_price' => '5.00']);
        Service::factory()->create(['service_category_id' => $category->id, 'name' => 'Colour printing', 'unit' => 'page', 'default_price' => '10.00']);
    }

    public function test_agent_contract_with_regenerated_mixed_order_and_explicit_retry(): void
    {
        $device = (string) Str::uuid();
        $pair = str_repeat('c', 48);
        DB::table('print_agent_devices')->insert(['id' => $device, 'shop_slot' => 1, 'pairing_hash' => hash('sha256', $pair), 'pairing_expires_at' => now()->addMinutes(10)]);
        $this->postJson(self::BASE.'/heartbeat', [])->assertUnauthorized();
        $this->postJson(self::BASE.'/heartbeat', ['agent_version' => '1', 'local_state' => 'ready', 'ready_modes' => ['bw']])->assertUnauthorized();
        $enroll = $this->postJson(self::BASE.'/enroll', ['pairing_code' => $pair, 'agent_version' => '1'])->assertCreated()->assertJsonPath('automatic_enabled', false);
        $secret = (string) $enroll->json('device_token');
        $this->assertDatabaseHas('print_agent_devices', ['id' => $device, 'token_hash' => hash('sha256', $secret), 'pairing_hash' => null]);
        $this->postJson(self::BASE.'/enroll', ['pairing_code' => $pair, 'agent_version' => '1'])->assertForbidden();
        $headers = ['Authorization' => 'Bearer '.$secret];
        $this->postJson(self::BASE.'/heartbeat', ['agent_version' => '1', 'local_state' => 'ready', 'ready_modes' => ['bw', 'colour']], $headers)->assertOk()->assertJsonPath('automatic_enabled', false);
        $this->artisan('print-agent:manage', ['action' => 'enable', 'id' => $device, '--confirmed' => true])->assertSuccessful();
        $token = (string) Str::uuid();
        $this->withSession(['scan_print_token' => $token]);
        $prepared = $this->post(route('scan-print.prepare-batch'), [
            'token' => $token, 'consent' => '1',
            'parts' => [
                ['document' => UploadedFile::fake()->createWithContent('bw.pdf', $this->pdf()), 'colour' => 'bw', 'copies' => 1],
                ['document' => UploadedFile::fake()->createWithContent('colour.pdf', $this->pdf()), 'colour' => 'colour', 'copies' => 2],
            ],
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('amount_paise', 2500);
        $this->postJson(route('scan-print.confirm-draft'), ['token' => $token, 'draft_id' => $prepared->json('id'), 'approved' => '1', 'payment_method' => 'cash'])->assertOk();
        $order = ScanPrintOrder::query()->firstOrFail();
        $parts = $order->parts()->get();
        $this->assertTrue($parts[0]->agent_ready);
        $this->assertTrue($parts[1]->agent_ready);
        $this->assertSame('manual', $order->dispatch_mode);
        $claimBody = ['ready_modes' => ['bw', 'colour']];
        $emptyKey = (string) Str::uuid();
        $this->postJson(self::BASE.'/claims', $claimBody, $headers + ['Idempotency-Key' => $emptyKey])->assertNoContent();
        $this->actingAs(User::factory()->operator([Permission::Jobs, Permission::Billing])->create());
        $this->postJson(route('scan-print.action', $order), ['action' => 'pay'])->assertOk();
        $this->assertSame('agent', $order->fresh()->dispatch_mode);
        $this->postJson(route('scan-print.action', $order), ['action' => 'start', 'part' => $parts[0]->id])->assertUnprocessable();
        $this->postJson(self::BASE.'/claims', $claimBody, $headers + ['Idempotency-Key' => $emptyKey])->assertNoContent();
        $claimKey = (string) Str::uuid();
        $claim = $this->postJson(self::BASE.'/claims', $claimBody, $headers + ['Idempotency-Key' => $claimKey])->assertOk()->assertJsonPath('artifact.mode', 'bw');
        $id = (string) $claim->json('attempt_id');
        $digest = (string) $claim->json('artifact.sha256');
        $this->postJson(self::BASE.'/claims', $claimBody, $headers + ['Idempotency-Key' => $claimKey])->assertOk()->assertJsonPath('attempt_id', $id);
        $this->postJson(self::BASE.'/claims', ['ready_modes' => ['colour']], $headers + ['Idempotency-Key' => $claimKey])->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
        $this->postJson(self::BASE.'/claims', $claimBody, $headers + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $this->get(self::BASE.'/attempts/'.$id.'/content', $headers)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->getJson(self::BASE.'/attempts/'.$id, $headers)->assertOk()->assertJsonPath('state', 'claimed');
        $this->getJson(self::BASE.'/attempts/'.$id, ['Authorization' => 'Bearer '.str_repeat('x', 64)])->assertUnauthorized();
        $this->postJson(self::BASE.'/attempts/'.$id.'/begin', ['sha256' => str_repeat('a', 64)], $headers + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $beginKey = (string) Str::uuid();
        $begin = $this->postJson(self::BASE.'/attempts/'.$id.'/begin', ['sha256' => $digest], $headers + ['Idempotency-Key' => $beginKey])->assertOk()->assertJsonPath('state', 'submission_authorized');
        $this->postJson(self::BASE.'/attempts/'.$id.'/begin', ['sha256' => $digest], $headers + ['Idempotency-Key' => $beginKey])->assertOk()->assertJsonPath('start_before', $begin->json('start_before'));
        $this->postJson(self::BASE.'/attempts/'.$id.'/begin', ['sha256' => $digest], $headers + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $eventKey = (string) Str::uuid();
        $event = ['state' => 'ambiguous', 'reason' => 'crash_after_marker'];
        $this->postJson(self::BASE.'/attempts/'.$id.'/events', $event, $headers + ['Idempotency-Key' => $eventKey])->assertOk();
        $this->postJson(self::BASE.'/attempts/'.$id.'/events', $event, $headers + ['Idempotency-Key' => $eventKey])->assertOk();
        $this->assertDatabaseCount('print_agent_events', 3);
        $this->postJson(self::BASE.'/claims', $claimBody, $headers + ['Idempotency-Key' => (string) Str::uuid()])->assertNoContent();
        $this->postJson(route('scan-print.action', $order), ['action' => 'resolve-retry', 'part' => $parts[0]->id])->assertUnprocessable();
        $this->postJson(route('scan-print.action', $order), ['action' => 'resolve-retry', 'part' => $parts[0]->id, 'confirmed' => '1'])->assertOk();
        $retry = $this->postJson(self::BASE.'/claims', $claimBody, $headers + ['Idempotency-Key' => (string) Str::uuid()])->assertOk()->assertJsonPath('artifact.position', 1);
        $retryId = (string) $retry->json('attempt_id');
        $this->assertNotSame($id, $retryId);
        $this->postJson(self::BASE.'/attempts/'.$retryId.'/begin', ['sha256' => $digest], $headers + ['Idempotency-Key' => (string) Str::uuid()])->assertOk();
        $this->postJson(self::BASE.'/attempts/'.$retryId.'/events', ['state' => 'spool_submitted', 'evidence' => ['spooler_job_id' => 9, 'spooler_status' => 16]], $headers + ['Idempotency-Key' => (string) Str::uuid()])->assertOk();
        $this->postJson(self::BASE.'/attempts/'.$retryId.'/events', ['state' => 'spooler_reported_printed', 'evidence' => ['spooler_job_id' => 9, 'spooler_status' => 0]], $headers + ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $this->postJson(self::BASE.'/attempts/'.$retryId.'/events', ['state' => 'spooler_reported_printed', 'evidence' => ['spooler_job_id' => 9, 'spooler_status' => 128]], $headers + ['Idempotency-Key' => (string) Str::uuid()])->assertOk();
        $colour = $this->postJson(self::BASE.'/claims', $claimBody, $headers + ['Idempotency-Key' => (string) Str::uuid()])->assertOk()->assertJsonPath('artifact.mode', 'colour')->assertJsonPath('artifact.copies', 2);
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame('completed', $parts[0]->fresh()->print_status);
        $this->artisan('print-agent:manage', ['action' => 'revoke', 'id' => $device])->assertSuccessful();
        $this->getJson(self::BASE.'/attempts/'.$colour->json('attempt_id'), $headers)->assertForbidden();
        $this->assertSame('printing', $parts[1]->fresh()->print_status);
    }

    public function test_disabled_api_rejects_requests_and_defaults_to_manual(): void
    {
        config(['print-agent.api_enabled' => false, 'print-agent.prepare_artifacts' => false, 'print-agent.auto_release' => false]);
        $this->postJson(self::BASE.'/enroll', ['pairing_code' => str_repeat('a', 32), 'agent_version' => '1'])->assertForbidden();
        $token = (string) Str::uuid();
        $this->withSession(['scan_print_token' => $token]);
        $prepared = $this->post(route('scan-print.prepare-batch'), [
            'token' => $token, 'consent' => '1', 'parts' => [['document' => UploadedFile::fake()->createWithContent('a4.pdf', $this->pdf()), 'colour' => 'bw', 'copies' => 1]],
        ], ['Accept' => 'application/json'])->assertOk();
        $this->postJson(route('scan-print.confirm-draft'), ['token' => $token, 'draft_id' => $prepared->json('id'), 'approved' => '1', 'payment_method' => 'cash'])->assertOk();
        $order = ScanPrintOrder::query()->firstOrFail();
        $this->actingAs(User::factory()->operator([Permission::Jobs, Permission::Billing])->create());
        $this->postJson(route('scan-print.action', $order), ['action' => 'pay'])->assertOk();
        $this->assertSame('manual', $order->fresh()->dispatch_mode);
        $part = $order->parts()->firstOrFail();
        $this->assertFalse($part->agent_ready);
        $this->postJson(route('scan-print.action', $order), ['action' => 'start', 'part' => $part->id])->assertOk();
    }

    private function pdf(): string
    {
        $pdf = "%PDF-1.4\n";
        $stream = "0 0 0 rg 10 10 50 50 re f\n";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R >>',
            '<< /Length '.strlen($stream)." >>\nstream\n".$stream.'endstream',
        ];
        $offsets = [];
        foreach ($objects as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1)." 0 obj\n".$object."\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 5\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        $pdf .= "trailer\n<< /Size 5 /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";

        return $pdf;
    }
}

<?php

namespace Tests\Feature\Tools;

use App\Enums\Permission;
use App\Models\PaymentMethod;
use App\Models\ScanPrintDraft;
use App\Models\ScanPrintOrder;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ScanPrintTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'scan-print.enabled' => true,
            'scan-print.upi_id' => 'shop@example',
        ]);
        Storage::fake('private');
        // These tests exercise the counter flow (cash / manual UPI), which is off by default.
        app(SettingsService::class)->set('scan_print.counter_payment', true);
        PaymentMethod::factory()->cash()->create();
        PaymentMethod::factory()->upi()->create();
        $category = ServiceCategory::factory()->create(['slug' => 'xerox-printing']);
        Service::factory()->create(['service_category_id' => $category->id, 'code' => 'KDH-RC-004', 'name' => 'Black & white printing', 'unit' => 'page', 'default_price' => '5.00']);
        Service::factory()->create(['service_category_id' => $category->id, 'name' => 'Colour printing', 'unit' => 'page', 'default_price' => '10.00']);
        Service::factory()->create(['service_category_id' => $category->id, 'name' => 'Colour Xerox', 'unit' => 'page', 'default_price' => '3.00']);
    }

    public function test_public_upload_calculates_price_and_duplicate_submission_is_idempotent(): void
    {
        $this->get(route('scan-print.customer'))->assertOk()->assertSessionHas('scan_print_token');
        $token = (string) session('scan_print_token');
        $this->post(route('scan-print.store'), $this->payload($token))->assertRedirect(route('scan-print.status', $token));
        $order = ScanPrintOrder::query()->firstOrFail();

        $this->assertSame(1000, $order->amount_paise);
        $this->assertSame(1, $order->pages);
        $this->assertTrue(Storage::disk('private')->exists((string) $order->path));
        $this->get(route('scan-print.status', $token))->assertOk()->assertSee('10.00')->assertDontSee((string) $order->path);
        $this->post(route('scan-print.store'), $this->payload($token))->assertRedirect(route('scan-print.status', $token));
        $this->assertDatabaseCount('scan_print_orders', 1);
        $this->assertCount(1, Storage::disk('private')->allFiles('scan-print'));
        $this->get(route('scan-print.document', $order))->assertRedirect(route('login'));
    }

    public function test_pickup_identity_groups_orders_for_one_browser_and_expires(): void
    {
        $token = (string) Str::uuid();
        $this->withSession(['scan_print_token' => $token])->post(route('scan-print.store'), array_replace($this->payload($token), [
            'pickup_name' => 'Guest Example',
            'guest_reference' => 'FORGED',
        ]))->assertRedirect(route('scan-print.status', $token));
        $first = ScanPrintOrder::query()->firstOrFail();
        $this->assertMatchesRegularExpression('/^[A-F0-9]{12}$/', (string) $first->guest_reference);
        $this->assertSame('Guest Example', $first->pickup_name);
        $this->get(route('scan-print.status', $token))->assertSee('Guest Example')->assertSee((string) $first->guest_reference);
        $this->get(route('scan-print.customer'))->assertSee('You already have an order from this phone');
        $this->post(route('scan-print.new'))->assertRedirect(route('scan-print.customer'));
        $this->get(route('scan-print.customer'))->assertOk();
        $secondToken = (string) session('scan_print_token');
        $this->assertNotSame($token, $secondToken);
        $this->post(route('scan-print.store'), $this->payload($secondToken))->assertRedirect();
        $second = ScanPrintOrder::query()->where('public_token', $secondToken)->firstOrFail();
        $this->assertSame($first->guest_reference, $second->guest_reference);
        $this->assertNull($second->pickup_name);

        $this->travel(24)->hours();
        $third = $this->createOrder();
        $this->assertNotSame($first->guest_reference, $third->guest_reference);
        $this->get(route('scan-print.status', $token))->assertDontSee('Guest Example')->assertDontSee((string) $first->guest_reference);
        $this->artisan('scan-print:prune')->assertSuccessful();
        $this->assertNull($first->fresh()->guest_reference);
        $this->assertNull($first->fresh()->pickup_name);
        $this->assertNull($second->fresh()->guest_reference);
        $this->assertNotNull($third->fresh()->guest_reference);
    }

    public function test_qr_is_separate_and_ajax_payment_updates_only_order(): void
    {
        $order = $this->createOrder();
        $this->get(route('scan-print.qr'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->operator([Permission::Customers])->create())
            ->get(route('scan-print.qr'))->assertForbidden();
        $this->actingAs(User::factory()->operator([Permission::Jobs, Permission::Billing])->create());
        $this->get(route('scan-print.qr'))->assertOk()->assertSee('Print QR poster')->assertSee(route('scan-print.customer'))->assertDontSee('Order #'.$order->id);
        $this->get(route('scan-print.index'))->assertOk()->assertSee('Shop QR &amp; rates', false)->assertDontSee('Print QR poster');
        $this->postJson(route('scan-print.action', $order), ['action' => 'pay'])
            ->assertOk()->assertJsonPath('message', 'Order updated.')->assertJsonStructure(['html', 'message']);
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame('queued', $order->fresh()->print_status);
        $this->postJson(route('scan-print.action', $order), ['action' => 'pay'])->assertUnprocessable();
    }

    public function test_invalid_files_ranges_and_untrusted_tokens_are_rejected(): void
    {
        $token = (string) Str::uuid();
        $this->withSession(['scan_print_token' => $token]);
        $this->post(route('scan-print.store'), array_replace($this->payload($token), [
            'document' => UploadedFile::fake()->create('malicious.html', 1, 'text/html'),
        ]))->assertSessionHasErrors('document');
        $this->post(route('scan-print.store'), array_replace($this->payload($token), [
            'last_page' => 2,
        ]))->assertSessionHasErrors('last_page');
        $this->post(route('scan-print.store'), $this->payload((string) Str::uuid()))->assertStatus(419);
        $this->assertDatabaseCount('scan_print_orders', 0);
    }

    public function test_operator_access_manual_payment_claim_retry_and_completion(): void
    {
        $order = $this->createOrder('upi');
        $unprivileged = User::factory()->operator([Permission::Customers])->create();
        $this->actingAs($unprivileged)->get(route('scan-print.index'))->assertForbidden();
        $this->post(route('scan-print.action', $order), ['action' => 'pay'])->assertForbidden();
        $operator = User::factory()->operator([Permission::Jobs, Permission::Billing])->create();
        $second = User::factory()->operator([Permission::Jobs, Permission::Billing])->create();
        $this->actingAs($operator)->get(route('scan-print.index'))->assertOk();
        $this->get(route('scan-print.document', ['order' => $order, 'print' => 1]))->assertForbidden();
        $this->post(route('scan-print.action', $order), ['action' => 'start'])->assertSessionHasErrors('order');
        $this->post(route('scan-print.action', $order), ['action' => 'pay'])->assertSessionHasErrors('reference');
        $this->post(route('scan-print.action', $order), ['action' => 'pay', 'reference' => '123456789012'])->assertRedirect(route('scan-print.index'));
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->post(route('scan-print.action', $order), ['action' => 'start'])->assertRedirect(route('scan-print.index'));
        $this->get(route('scan-print.document', ['order' => $order, 'print' => 1]))->assertOk();
        $this->actingAs($second)->post(route('scan-print.action', $order), ['action' => 'start'])->assertSessionHasErrors('order');
        $this->get(route('scan-print.document', ['order' => $order, 'print' => 1]))->assertForbidden();
        $this->post(route('scan-print.action', $order), ['action' => 'complete'])->assertSessionHasErrors('order');
        $this->actingAs($operator)->post(route('scan-print.action', $order), ['action' => 'fail'])->assertRedirect(route('scan-print.index'));
        $this->post(route('scan-print.action', $order), ['action' => 'start'])->assertRedirect(route('scan-print.index'));
        $this->post(route('scan-print.action', $order), ['action' => 'complete'])->assertRedirect(route('scan-print.index'));
        $this->assertDatabaseHas('scan_print_orders', ['id' => $order->id, 'payment_status' => 'paid', 'print_status' => 'completed', 'print_attempts' => 2]);
        $this->post(route('scan-print.action', $order), ['action' => 'start'])->assertSessionHasErrors('order');
    }

    public function test_cash_confirmation_requires_billing_permission_and_expiry_deletes_document(): void
    {
        $order = $this->createOrder();
        $operator = User::factory()->operator([Permission::Jobs])->create();
        $this->actingAs($operator)->post(route('scan-print.action', $order), ['action' => 'pay'])->assertForbidden();
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post(route('scan-print.action', $order), ['action' => 'pay'])->assertRedirect(route('scan-print.index'));
        $this->assertDatabaseHas('scan_print_orders', ['id' => $order->id, 'payment_status' => 'paid']);
        $path = (string) $order->path;
        $this->travel(24)->hours();
        $this->get(route('scan-print.document', $order))->assertNotFound();
        $this->artisan('scan-print:prune')->assertSuccessful();
        $this->assertFalse(Storage::disk('private')->exists($path));
        $this->assertNull($order->fresh()->path);
        $this->artisan('scan-print:prune')->assertSuccessful();
    }

    public function test_unpaid_order_can_be_cancelled_and_cannot_be_printed(): void
    {
        $order = $this->createOrder();
        $this->actingAs(User::factory()->admin()->create());
        $this->post(route('scan-print.action', $order), ['action' => 'cancel'])->assertRedirect(route('scan-print.index'));
        $this->assertDatabaseHas('scan_print_orders', ['id' => $order->id, 'payment_status' => 'pending', 'print_status' => 'cancelled']);
        $this->post(route('scan-print.action', $order), ['action' => 'pay'])->assertSessionHasErrors('order');
    }

    public function test_pdf_page_count_is_verified_by_server(): void
    {
        $token = (string) Str::uuid();
        $this->withSession(['scan_print_token' => $token]);
        $pdf = "%PDF-1.4\n";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R 4 0 R] /Count 2 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] >>',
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
        $this->post(route('scan-print.store'), array_replace($this->payload($token), [
            'document' => UploadedFile::fake()->createWithContent('two.pdf', $pdf),
            'pages' => 1,
            'amount_paise' => 1,
        ]))->assertRedirect(route('scan-print.status', $token));
        $this->assertDatabaseHas('scan_print_orders', ['pages' => 2, 'amount_paise' => 2000]);
    }

    public function test_prepared_draft_is_private_and_confirmed_once_at_master_price(): void
    {
        $token = (string) Str::uuid();
        $this->withSession(['scan_print_token' => $token]);
        $this->get(route('scan-print.editor'))->assertOk();
        $response = $this->post(route('scan-print.prepare'), [
            'token' => $token,
            'document' => UploadedFile::fake()->createWithContent('prepared.pdf', $this->draftPdf()),
            'colour' => 'bw',
            'copies' => 2,
            'consent' => '1',
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('pages', 2)->assertJsonPath('amount_paise', 2000);
        $id = $response->json('id');
        $draft = ScanPrintDraft::query()->findOrFail($id);
        $this->assertDatabaseCount('scan_print_orders', 0);
        $this->assertTrue(Storage::disk('private')->exists($draft->path));
        $this->get(route('scan-print.draft-preview', $id))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->withSession(['scan_print_token' => (string) Str::uuid()])->get(route('scan-print.draft-preview', $id))->assertNotFound();
        $this->withSession(['scan_print_token' => $token]);
        $payload = ['token' => $token, 'draft_id' => $id, 'payment_method' => 'cash', 'approved' => '1', 'amount_paise' => 1];
        $this->postJson(route('scan-print.confirm-draft'), $payload)->assertOk()->assertJsonPath('status_url', route('scan-print.status', $token));
        $this->postJson(route('scan-print.confirm-draft'), $payload)->assertOk();
        $this->assertDatabaseCount('scan_print_orders', 1);
        $this->assertDatabaseCount('scan_print_drafts', 0);
        $this->assertDatabaseHas('scan_print_orders', ['public_token' => $token, 'path' => $draft->path, 'amount_paise' => 2000, 'payment_status' => 'pending']);
    }

    public function test_draft_expiry_and_changed_price_prevent_confirmation(): void
    {
        $token = (string) Str::uuid();
        $this->withSession(['scan_print_token' => $token]);
        $response = $this->post(route('scan-print.prepare'), [
            'token' => $token,
            'document' => UploadedFile::fake()->createWithContent('prepared.pdf', $this->draftPdf()),
            'colour' => 'bw',
            'copies' => 1,
            'consent' => '1',
        ], ['Accept' => 'application/json'])->assertOk();
        $id = $response->json('id');
        $draft = ScanPrintDraft::query()->findOrFail($id);
        Service::query()->where('code', 'KDH-RC-004')->update(['default_price' => '7.25']);
        $payload = ['token' => $token, 'draft_id' => $id, 'payment_method' => 'cash', 'approved' => '1'];
        $this->postJson(route('scan-print.confirm-draft'), $payload)->assertConflict();
        $this->travel(16)->minutes();
        $this->get(route('scan-print.draft-preview', $id))->assertNotFound();
        $this->postJson(route('scan-print.confirm-draft'), $payload)->assertNotFound();
        $this->artisan('scan-print:prune')->assertSuccessful();
        $this->assertFalse(Storage::disk('private')->exists($draft->path));
        $this->assertDatabaseCount('scan_print_drafts', 0);
        $this->assertDatabaseCount('scan_print_orders', 0);
    }

    public function test_mixed_order_has_one_payment_and_serial_independent_print_parts(): void
    {
        $token = (string) Str::uuid();
        $this->withSession(['scan_print_token' => $token]);
        $response = $this->post(route('scan-print.prepare-batch'), [
            'token' => $token,
            'consent' => '1',
            'parts' => [
                ['document' => UploadedFile::fake()->createWithContent('bw.pdf', $this->draftPdf()), 'colour' => 'bw', 'copies' => 1],
                ['document' => UploadedFile::fake()->createWithContent('colour.pdf', $this->draftPdf()), 'colour' => 'colour', 'copies' => 2],
            ],
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('pages', 4)->assertJsonPath('impressions', 6)->assertJsonPath('amount_paise', 5000);
        $id = $response->json('id');
        $this->get(route('scan-print.draft-preview', ['draft' => $id, 'page' => 3]))->assertOk();
        $payload = ['token' => $token, 'draft_id' => $id, 'payment_method' => 'cash', 'approved' => '1'];
        $this->postJson(route('scan-print.confirm-draft'), $payload)->assertOk();
        $this->postJson(route('scan-print.confirm-draft'), $payload)->assertOk();
        $order = ScanPrintOrder::query()->firstOrFail();
        $parts = $order->parts()->get();
        $first = $parts[0];
        $second = $parts[1];
        $this->assertDatabaseCount('scan_print_orders', 1);
        $this->assertDatabaseCount('scan_print_parts', 2);
        $this->assertSame(5000, $order->amount_paise);
        $this->assertSame('portrait', $first->orientation);
        $this->assertNotSame($first->artifact_id, $second->artifact_id);
        $this->assertSame(strlen($this->draftPdf()), $first->byte_length);
        $this->assertCount(2, Storage::disk('private')->allFiles('scan-print'));
        $operator = User::factory()->operator([Permission::Jobs, Permission::Billing])->create();
        $this->actingAs($operator);
        $this->postJson(route('scan-print.action', $order), ['action' => 'start', 'part' => $first->id])->assertUnprocessable();
        $this->postJson(route('scan-print.action', $order), ['action' => 'pay'])->assertOk();
        $this->postJson(route('scan-print.action', $order), ['action' => 'start', 'part' => $second->id])->assertUnprocessable();
        $this->postJson(route('scan-print.action', $order), ['action' => 'start', 'part' => $first->id])->assertOk();
        $this->get(route('scan-print.document', ['order' => $order, 'part' => $first->id, 'print' => 1]))->assertOk();
        $this->get(route('scan-print.document', ['order' => $order, 'part' => $second->id, 'print' => 1]))->assertForbidden();
        $this->postJson(route('scan-print.action', $order), ['action' => 'complete', 'part' => $first->id])->assertOk();
        $this->assertSame('queued', $order->fresh()->print_status);
        $this->postJson(route('scan-print.action', $order), ['action' => 'start', 'part' => $second->id])->assertOk();
        $this->postJson(route('scan-print.action', $order), ['action' => 'fail', 'part' => $second->id])->assertOk();
        $this->postJson(route('scan-print.action', $order), ['action' => 'start', 'part' => $first->id])->assertUnprocessable();
        $this->postJson(route('scan-print.action', $order), ['action' => 'start', 'part' => $second->id])->assertOk();
        $this->postJson(route('scan-print.action', $order), ['action' => 'complete', 'part' => $second->id])->assertOk();
        $this->assertSame('completed', $order->fresh()->print_status);
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame(1, $first->fresh()->print_attempts);
        $this->assertSame(2, $second->fresh()->print_attempts);
        $this->travel(24)->hours();
        $this->artisan('scan-print:prune')->assertSuccessful();
        $this->assertCount(0, Storage::disk('private')->allFiles('scan-print'));
        $this->assertNull($second->fresh()->path);
    }

    public function test_batch_rejects_non_a4_and_changed_artifact(): void
    {
        $token = (string) Str::uuid();
        $this->withSession(['scan_print_token' => $token]);
        $bad = str_replace('595 842', '612 792', $this->draftPdf());
        $this->post(route('scan-print.prepare-batch'), [
            'token' => $token,
            'consent' => '1',
            'parts' => [['document' => UploadedFile::fake()->createWithContent('letter.pdf', $bad), 'colour' => 'bw', 'copies' => 1]],
        ], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->assertDatabaseCount('scan_print_drafts', 0);
        $this->assertCount(0, Storage::disk('private')->allFiles('scan-print'));

        $response = $this->post(route('scan-print.prepare-batch'), [
            'token' => $token,
            'consent' => '1',
            'parts' => [['document' => UploadedFile::fake()->createWithContent('a4.pdf', $this->draftPdf()), 'colour' => 'bw', 'copies' => 1]],
        ], ['Accept' => 'application/json'])->assertOk();
        $draft = ScanPrintDraft::query()->findOrFail($response->json('id'));
        Storage::disk('private')->put($draft->path, 'tampered');
        $this->postJson(route('scan-print.confirm-draft'), ['token' => $token, 'draft_id' => $draft->id, 'approved' => '1', 'payment_method' => 'cash'])->assertConflict();
        $this->assertDatabaseCount('scan_print_orders', 0);
        $this->travel(16)->minutes();
        $this->artisan('scan-print:prune')->assertSuccessful();
        $this->assertCount(0, Storage::disk('private')->allFiles('scan-print'));
    }

    private function draftPdf(): string
    {
        $pdf = "%PDF-1.4\n";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R 4 0 R] /Count 2 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] >>',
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

    public function test_master_rate_updates_apply_to_new_orders_only(): void
    {
        $oldOrder = $this->createOrder();
        Service::query()->where('code', 'KDH-RC-004')->update(['default_price' => '7.25']);
        $this->get(route('scan-print.customer'))->assertOk()->assertSee('₹7.25');
        $newOrder = $this->createOrder();
        $this->assertSame(500, $oldOrder->fresh()->unit_paise);
        $this->assertSame(1000, $oldOrder->fresh()->amount_paise);
        $this->assertSame(725, $newOrder->unit_paise);
        $this->assertSame(1450, $newOrder->amount_paise);

        $token = (string) Str::uuid();
        $this->withSession(['scan_print_token' => $token])->post(route('scan-print.store'), array_replace($this->payload($token), [
            'colour' => 'colour',
        ]))->assertRedirect(route('scan-print.status', $token));
        $this->assertDatabaseHas('scan_print_orders', ['public_token' => $token, 'unit_paise' => 1000, 'amount_paise' => 2000]);
    }

    public function test_missing_or_inactive_master_rate_never_uses_xerox_or_stale_price(): void
    {
        Service::query()->where('name', 'Colour printing')->update(['is_active' => false]);
        $this->get(route('scan-print.customer'))->assertOk()->assertDontSee('value="colour"', false);
        $token = (string) Str::uuid();
        $this->withSession(['scan_print_token' => $token])->post(route('scan-print.store'), array_replace($this->payload($token), [
            'colour' => 'colour',
        ]))->assertSessionHasErrors('colour');
        Service::query()->where('code', 'KDH-RC-004')->update(['unit' => 'pcs']);
        $this->get(route('scan-print.customer'))->assertOk()->assertSee('Online printing is currently unavailable');
        $this->post(route('scan-print.store'), $this->payload($token))->assertSessionHasErrors('colour');
        $this->assertDatabaseCount('scan_print_orders', 0);
    }

    public function test_disabled_uploads_are_not_available(): void
    {
        config(['scan-print.enabled' => false]);
        $this->get(route('scan-print.customer'))->assertNotFound();
    }

    /** @return array<string, mixed> */
    private function payload(string $token, string $method = 'cash'): array
    {
        return [
            'token' => $token,
            'document' => UploadedFile::fake()->createWithContent('sample.png', (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=')),
            'colour' => 'bw',
            'copies' => 2,
            'payment_method' => $method,
            'consent' => '1',
        ];
    }

    private function createOrder(string $method = 'cash'): ScanPrintOrder
    {
        $token = (string) Str::uuid();
        $this->withSession(['scan_print_token' => $token])->post(route('scan-print.store'), $this->payload($token, $method))->assertRedirect();

        return ScanPrintOrder::query()->where('public_token', $token)->firstOrFail();
    }
}

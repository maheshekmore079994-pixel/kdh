<?php

namespace Tests\Feature\Tools;

use App\Enums\Permission;
use App\Livewire\Configuration\ScanPrint as ScanPrintConfig;
use App\Livewire\ScanPrint\Queue;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\ScanPrintOrder;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\ReportService;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Scan & Print money must land in the books: a confirmed payment creates a paid walk-in invoice
 * and a receipt, so sales and receipts reports include it. Settings override the env config.
 */
class ScanPrintAccountingTest extends TestCase
{
    use RefreshDatabase;

    private Service $bw;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scan-print.enabled' => true, 'scan-print.upi_id' => '']);
        Storage::fake('private');
        app(SettingsService::class)->set('scan_print.counter_payment', true);
        PaymentMethod::factory()->cash()->create();
        PaymentMethod::factory()->upi()->create();
        $category = ServiceCategory::factory()->create(['slug' => 'xerox-printing']);
        $this->bw = Service::factory()->create(['service_category_id' => $category->id, 'name' => 'Black & white printing', 'unit' => 'page', 'default_price' => '2.50']);
        Service::factory()->create(['service_category_id' => $category->id, 'name' => 'Colour printing', 'unit' => 'page', 'default_price' => '10.00']);
    }

    public function test_confirming_cash_creates_a_paid_walk_in_invoice_and_receipt_in_reports(): void
    {
        $order = $this->order(copies: 3);
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)->test(Queue::class)->call('startPay', $order->id)->assertHasNoErrors();

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertNotNull($order->invoice_id);

        $invoice = Invoice::query()->findOrFail($order->invoice_id);
        $this->assertNull($invoice->customer_id);
        $this->assertSame('paid', $invoice->status->value);
        $this->assertSame('7.50', $invoice->total);
        $this->assertSame('0.00', $invoice->balance_due);
        $this->assertSame('0.00', $invoice->tax_amount);
        $this->assertSame($this->bw->id, $invoice->items()->first()->service_id);
        $this->assertSame('3.000', $invoice->items()->first()->quantity);

        $payment = Payment::query()->where('invoice_id', $invoice->id)->firstOrFail();
        $this->assertSame('7.50', $payment->amount);
        $this->assertSame('cash', $payment->method->code);

        $today = CarbonImmutable::today();
        $reports = app(ReportService::class);
        $this->assertSame('7.50', $reports->salesSummary($today, $today)['total']);
        $this->assertSame('7.50', $reports->receiptsByMethod($today, $today)['total']);

        // Confirming twice never bills twice.
        Livewire::actingAs($admin)->test(Queue::class)->call('startPay', $order->id);
        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_upi_confirmation_needs_a_reference_and_records_it_on_the_receipt(): void
    {
        app(SettingsService::class)->set('scan_print.upi_id', 'shop@okaxis');
        $order = $this->order(method: 'upi');
        $admin = User::factory()->admin()->create();

        $component = Livewire::actingAs($admin)->test(Queue::class)->call('startPay', $order->id);
        $this->assertSame('pending', $order->fresh()->payment_status);

        $component->set('reference', '12')->call('confirmPay')->assertHasErrors(['reference']);
        $component->set('reference', 'UPI123456789')->call('confirmPay')->assertHasNoErrors();

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('UPI123456789', $order->payment_reference);
        $this->assertSame('UPI123456789', Payment::query()->firstOrFail()->reference);
        $this->assertSame('upi', Payment::query()->firstOrFail()->method->code);
    }

    public function test_queue_actions_respect_permissions(): void
    {
        $order = $this->order();
        $jobsOnly = User::factory()->operator([Permission::Jobs])->create();

        Livewire::actingAs($jobsOnly)->test(Queue::class)->assertOk()->assertSee('#'.$order->id)->assertSee('Ask a billing user');
        Livewire::actingAs($jobsOnly)->test(Queue::class)->call('startPay', $order->id)->assertForbidden();
        $this->assertSame('pending', $order->fresh()->payment_status);

        Livewire::actingAs(User::factory()->operator([Permission::Customers])->create())->test(Queue::class)->assertForbidden();

        $billing = User::factory()->operator([Permission::Jobs, Permission::Billing])->create();
        Livewire::actingAs($billing)->test(Queue::class)->call('startPay', $order->id)->assertHasNoErrors();
        Livewire::actingAs($jobsOnly)->test(Queue::class)->call('act', $order->id, 'start')->assertHasNoErrors();
        $this->assertSame('printing', $order->fresh()->print_status);
        Livewire::actingAs($jobsOnly)->test(Queue::class)->call('act', $order->id, 'complete')->assertHasNoErrors();
        $this->assertSame('completed', $order->fresh()->print_status);
    }

    public function test_settings_override_env_config_for_enabled_and_upi(): void
    {
        config(['scan-print.enabled' => false]);
        $this->get(route('scan-print.customer'))->assertNotFound();
        $this->get(route('home'))->assertOk()->assertDontSee(route('scan-print.customer'));

        $admin = User::factory()->admin()->create();
        Livewire::actingAs($admin)->test(ScanPrintConfig::class)
            ->set('enabled', true)->set('upiId', 'not a upi id')->call('save')->assertHasErrors(['upiId'])
            ->set('upiId', 'shop@okaxis')->call('save')->assertHasNoErrors();

        $this->assertTrue(app(SettingsService::class)->scanPrintEnabled());
        $this->assertSame('shop@okaxis', app(SettingsService::class)->scanPrintUpiId());
        $this->get(route('scan-print.customer'))->assertOk()->assertSee('value="upi"', false);
        $this->get(route('home'))->assertOk()->assertSee(route('scan-print.customer'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'settings.scan_print.updated']);

        Livewire::actingAs(User::factory()->operator([Permission::Jobs])->create())->test(ScanPrintConfig::class)->assertForbidden();
    }

    private function order(string $method = 'cash', int $copies = 1): ScanPrintOrder
    {
        $token = (string) Str::uuid();
        $png = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=');
        $this->withSession(['scan_print_token' => $token])->post(route('scan-print.store'), [
            'token' => $token,
            'document' => UploadedFile::fake()->createWithContent('sample.png', $png),
            'colour' => 'bw',
            'copies' => $copies,
            'payment_method' => $method,
            'consent' => '1',
        ])->assertRedirect();

        return ScanPrintOrder::query()->where('public_token', $token)->firstOrFail();
    }
}

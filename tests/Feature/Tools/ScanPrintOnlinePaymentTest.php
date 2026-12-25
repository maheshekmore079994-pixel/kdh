<?php

namespace Tests\Feature\Tools;

use App\Livewire\Configuration\ScanPrint as ScanPrintSettings;
use App\Livewire\ScanPrint\Queue;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\ScanPrintOrder;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Setting;
use App\Models\User;
use App\Services\SettingsService;
use App\Support\SystemActor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class ScanPrintOnlinePaymentTest extends TestCase
{
    use RefreshDatabase;

    private const KEY_SECRET = 'test-key-secret-123';

    private const WEBHOOK_SECRET = 'test-webhook-secret-456';

    protected function setUp(): void
    {
        parent::setUp();
        config(['scan-print.enabled' => true, 'scan-print.upi_id' => '']);
        Storage::fake('private');
        PaymentMethod::factory()->cash()->create();
        PaymentMethod::factory()->upi()->create();
        // The "online" payment method is created by the migration itself.
        $category = ServiceCategory::factory()->create(['slug' => 'xerox-printing']);
        Service::factory()->create(['service_category_id' => $category->id, 'name' => 'Black & white printing', 'unit' => 'page', 'default_price' => '5.00']);
        Service::factory()->create(['service_category_id' => $category->id, 'name' => 'Colour printing', 'unit' => 'page', 'default_price' => '10.00']);

        $settings = app(SettingsService::class);
        $settings->set('scan_print.razorpay_key_id', 'rzp_test_ABC123');
        $settings->setSecret('scan_print.razorpay_key_secret', self::KEY_SECRET);
        $settings->setSecret('scan_print.razorpay_webhook_secret', self::WEBHOOK_SECRET);
    }

    public function test_online_is_the_default_choice_and_counter_payment_is_off_until_enabled(): void
    {
        $page = $this->get('/scan-print')->assertOk();
        $page->assertSee('Pay online')->assertSee('Test mode')->assertDontSee('Cash at counter');
        $token = (string) session('scan_print_token');

        $this->post('/scan-print', $this->upload($token, 'cash'))->assertSessionHasErrors('payment_method');
        $this->assertSame(0, ScanPrintOrder::query()->count());

        $this->post('/scan-print', $this->upload($token, 'online'))->assertRedirect(route('scan-print.status', $token));
        $order = ScanPrintOrder::query()->firstOrFail();
        $this->assertSame('online', $order->payment_method);
        $this->assertSame(1000, $order->amount_paise);

        app(SettingsService::class)->set('scan_print.counter_payment', true);
        $this->post('/scan-print/new');
        $this->get('/scan-print')->assertSee('Pay online')->assertSee('Cash at counter');
    }

    public function test_status_page_creates_the_razorpay_order_once_and_offers_checkout(): void
    {
        Http::fake(['api.razorpay.com/v1/orders' => Http::response(['id' => 'order_T1', 'amount' => 1000, 'status' => 'created'])]);
        $order = $this->order();

        $this->get(route('scan-print.status', $order->public_token))->assertOk()
            ->assertSee('Pay ₹10.00 securely')->assertSee('Test mode: no real money')->assertSee('checkout.razorpay.com', false);
        $this->get(route('scan-print.status', $order->public_token))->assertOk();

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request['amount'] === 1000 && $request['currency'] === 'INR' && $request['receipt'] === 'SP-'.$order->id && $request['payment_capture'] === 1);
        $this->assertSame('order_T1', $order->refresh()->gateway_order_id);
    }

    public function test_gateway_outage_shows_a_retryable_message_instead_of_an_error_page(): void
    {
        Http::fake(['api.razorpay.com/v1/orders' => Http::response(['error' => ['description' => 'Authentication failed']], 401)]);
        $order = $this->order();

        $this->get(route('scan-print.status', $order->public_token))->assertOk()->assertSee('temporarily unavailable')->assertSee('Authentication failed');
        $this->assertNull($order->refresh()->gateway_order_id);
    }

    public function test_verified_checkout_signature_records_payment_bill_and_receipt_exactly_once(): void
    {
        $order = $this->order(gatewayOrderId: 'order_T1');
        $payload = ['token' => $order->public_token, 'razorpay_payment_id' => 'pay_P1', 'razorpay_order_id' => 'order_T1', 'razorpay_signature' => hash_hmac('sha256', 'order_T1|pay_P1', self::KEY_SECRET)];

        $this->postJson(route('scan-print.payment.verify'), ['razorpay_signature' => 'bad'] + $payload)->assertStatus(422);
        $this->assertSame('pending', $order->refresh()->payment_status);

        $this->postJson(route('scan-print.payment.verify'), $payload)->assertOk()->assertJsonPath('status', 'paid');
        $this->postJson(route('scan-print.payment.verify'), $payload)->assertOk()->assertJsonPath('status', 'already_paid');

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('pay_P1', $order->payment_reference);
        $this->assertSame(SystemActor::razorpay()->id, $order->paid_by);
        $this->assertSame(1, Invoice::query()->count());

        $invoice = Invoice::query()->findOrFail($order->invoice_id);
        $this->assertSame('10.00', $invoice->total);
        $this->assertSame('0.00', $invoice->balance_due);
        $payment = Payment::query()->where('invoice_id', $invoice->id)->firstOrFail();
        $this->assertSame('online', $payment->method->code);
        $this->assertSame('pay_P1', $payment->reference);
        $this->assertSame(SystemActor::razorpay()->id, $payment->received_by);
        $this->assertFalse(SystemActor::razorpay()->is_active, 'the system actor can never sign in');
        $this->assertTrue(AuditLog::query()->where('action', 'scan-print.paid_online')->exists());

        $this->get(route('scan-print.status', $order->public_token))->assertSee('Received, thank you.')->assertDontSee('Pay ₹10.00 securely');
    }

    public function test_webhook_needs_a_valid_signature_and_matching_amount_and_is_idempotent(): void
    {
        $order = $this->order(gatewayOrderId: 'order_T2');
        $event = fn (int $amount, string $paymentId = 'pay_W1') => json_encode(['event' => 'payment.captured', 'payload' => ['payment' => ['entity' => ['id' => $paymentId, 'order_id' => 'order_T2', 'amount' => $amount, 'status' => 'captured']]]]);
        $post = fn (string $body, ?string $signature) => $this->call('POST', route('scan-print.webhooks.razorpay'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => $signature ?? ''], $body);

        $post($event(1000), 'nonsense')->assertStatus(400);
        $post($event(1000), null)->assertStatus(400);
        $this->assertSame('pending', $order->refresh()->payment_status);

        $wrongAmount = $event(900);
        $post($wrongAmount, hash_hmac('sha256', $wrongAmount, self::WEBHOOK_SECRET))->assertOk()->assertJsonPath('result', 'ignored');
        $this->assertSame('pending', $order->refresh()->payment_status);

        $body = $event(1000);
        $post($body, hash_hmac('sha256', $body, self::WEBHOOK_SECRET))->assertOk()->assertJsonPath('result', 'paid');
        $post($body, hash_hmac('sha256', $body, self::WEBHOOK_SECRET))->assertOk()->assertJsonPath('result', 'already_paid');

        $this->assertSame('paid', $order->refresh()->payment_status);
        $this->assertSame(1, Invoice::query()->count());
        $this->assertSame(1, Payment::query()->count());

        // A second, different payment for the same order is logged for a manual refund, never billed twice.
        $second = $event(1000, 'pay_W2');
        $post($second, hash_hmac('sha256', $second, self::WEBHOOK_SECRET))->assertOk()->assertJsonPath('result', 'already_paid');
        $this->assertSame(1, Payment::query()->count());
        $this->assertTrue(AuditLog::query()->where('action', 'scan-print.duplicate_payment')->exists());
    }

    public function test_operator_can_check_payment_at_razorpay_but_cannot_mark_an_online_order_paid_by_hand(): void
    {
        Http::fake(['api.razorpay.com/v1/orders/order_T3/payments' => Http::response(['items' => [
            ['id' => 'pay_R0', 'order_id' => 'order_T3', 'amount' => 1000, 'status' => 'failed'],
            ['id' => 'pay_R1', 'order_id' => 'order_T3', 'amount' => 1000, 'status' => 'captured'],
        ]])]);
        $order = $this->order(gatewayOrderId: 'order_T3');
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)->test(Queue::class)->call('startPay', $order->id);
        $this->assertSame('pending', $order->refresh()->payment_status, 'online orders are only paid through the gateway');

        Livewire::actingAs($admin)->test(Queue::class)->assertSee('Awaiting online payment')->call('check', $order->id);
        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('pay_R1', $order->payment_reference);
        $this->assertNotNull($order->invoice_id);
    }

    public function test_refund_returns_the_money_reverses_the_receipt_and_cancels_the_bill(): void
    {
        Http::fake(['api.razorpay.com/v1/payments/pay_P9/refund' => Http::response(['id' => 'rfnd_1', 'amount' => 1000, 'status' => 'processed'])]);
        $order = $this->order(gatewayOrderId: 'order_T9');
        $this->postJson(route('scan-print.payment.verify'), ['token' => $order->public_token, 'razorpay_payment_id' => 'pay_P9', 'razorpay_order_id' => 'order_T9', 'razorpay_signature' => hash_hmac('sha256', 'order_T9|pay_P9', self::KEY_SECRET)])->assertOk();
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)->test(Queue::class)
            ->call('startRefund', $order->id)
            ->set('refundReason', 'Printer out of toner')
            ->call('confirmRefund')->assertHasNoErrors();

        $order->refresh();
        $this->assertSame('refunded', $order->payment_status);
        $this->assertSame('cancelled', $order->print_status);
        $this->assertSame('rfnd_1', $order->refund_reference);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/payments/pay_P9/refund') && $request['amount'] === 1000);

        $invoice = Invoice::query()->findOrFail($order->invoice_id);
        $this->assertSame('cancelled', $invoice->status->value);
        $this->assertNotNull(Payment::query()->where('invoice_id', $invoice->id)->firstOrFail()->reversed_at);
        $this->assertTrue(AuditLog::query()->where('action', 'scan-print.refunded')->exists());

        // Nothing can be printed and the money cannot be refunded twice.
        Livewire::actingAs($admin)->test(Queue::class)->call('act', $order->id, 'start');
        $this->assertSame('cancelled', $order->refresh()->print_status);
        Livewire::actingAs($admin)->test(Queue::class)->call('startRefund', $order->id)->set('refundReason', 'Again please')->call('confirmRefund');
        Http::assertSentCount(1);
        $this->get(route('scan-print.status', $order->public_token))->assertSee('Refunded');
    }

    public function test_settings_store_secrets_encrypted_and_never_audit_them(): void
    {
        $admin = User::factory()->admin()->create();
        app(SettingsService::class)->setMany(['scan_print.razorpay_key_id' => '', 'scan_print.razorpay_key_secret' => '', 'scan_print.razorpay_webhook_secret' => '']);

        Livewire::actingAs($admin)->test(ScanPrintSettings::class)
            ->set('enabled', true)
            ->set('razorpayKeyId', 'rzp_live_XYZ')
            ->set('razorpayKeySecret', 'live-secret')
            ->set('razorpayWebhookSecret', 'hook-secret')
            ->call('save')->assertHasNoErrors()
            ->assertSet('razorpayKeySecret', '')
            ->assertSet('hasKeySecret', true);

        $stored = (string) Setting::query()->where('key', 'scan_print.razorpay_key_secret')->value('value');
        $this->assertStringNotContainsString('live-secret', $stored);
        $this->assertSame('live-secret', Crypt::decryptString(json_decode($stored, true)));
        $gateway = app(SettingsService::class)->scanPrintGateway();
        $this->assertSame(['key_id' => 'rzp_live_XYZ', 'key_secret' => 'live-secret', 'webhook_secret' => 'hook-secret', 'mode' => 'live'], $gateway);

        $audit = AuditLog::query()->where('action', 'settings.scan_print.updated')->latest('id')->firstOrFail();
        $this->assertStringNotContainsString('live-secret', json_encode($audit->new_values));
        $this->assertStringNotContainsString('hook-secret', json_encode($audit->new_values));
        $this->assertSame(['key_secret', 'webhook_secret'], $audit->new_values['secrets_changed']);

        Livewire::actingAs($admin)->test(ScanPrintSettings::class)->set('razorpayKeyId', 'not-a-key')->call('save')->assertHasErrors('razorpayKeyId');

        $operator = User::factory()->operator([])->create();
        Livewire::actingAs($operator)->test(ScanPrintSettings::class)->assertForbidden();
    }

    /** @return array<string, mixed> */
    private function upload(string $token, string $method): array
    {
        return [
            'token' => $token,
            'document' => UploadedFile::fake()->image('photo.png', 600, 800),
            'colour' => 'bw',
            'copies' => 2,
            'payment_method' => $method,
            'consent' => '1',
        ];
    }

    private function order(?string $gatewayOrderId = null): ScanPrintOrder
    {
        $path = 'scan-print/'.Str::uuid().'.png';
        Storage::disk('private')->put($path, UploadedFile::fake()->image('photo.png', 600, 800)->getContent());

        return ScanPrintOrder::query()->create([
            'public_token' => (string) Str::uuid(),
            'pickup_name' => 'Test Guest',
            'path' => $path,
            'mime' => 'image/png',
            'pages' => 1,
            'first_page' => 1,
            'last_page' => 1,
            'copies' => 2,
            'colour' => 'bw',
            'unit_paise' => 500,
            'amount_paise' => 1000,
            'payment_method' => 'online',
            'gateway_order_id' => $gatewayOrderId,
            'expires_at' => now()->addHours(24),
        ]);
    }
}

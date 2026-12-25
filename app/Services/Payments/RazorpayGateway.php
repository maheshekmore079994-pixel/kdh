<?php

namespace App\Services\Payments;

use App\Exceptions\DomainException;
use App\Services\SettingsService;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Thin, settings-driven Razorpay client for Scan & Print online payments.
 *
 * Only the pieces the shop needs: create an order, verify the two signatures, read payments back for
 * reconciliation and issue a full refund. Keys live in Settings (secrets encrypted at rest); test-mode keys
 * (rzp_test_…) never move real money, so the owner can switch to the live keys later without a code change.
 */
class RazorpayGateway
{
    public const BASE_URL = 'https://api.razorpay.com/v1';

    public function __construct(private readonly SettingsService $settings) {}

    public function configured(): bool
    {
        $gateway = $this->settings->scanPrintGateway();

        return $gateway['key_id'] !== '' && $gateway['key_secret'] !== '';
    }

    public function keyId(): string
    {
        return $this->settings->scanPrintGateway()['key_id'];
    }

    /** "test" for rzp_test_ keys, "live" for rzp_live_ keys, "" when not configured. */
    public function mode(): string
    {
        return $this->settings->scanPrintGateway()['mode'];
    }

    public function webhookConfigured(): bool
    {
        return $this->settings->scanPrintGateway()['webhook_secret'] !== '';
    }

    /**
     * Create a Razorpay order for an exact paise amount. Orders are immutable on Razorpay's side, so a new
     * amount always needs a new order. Payments are auto-captured so "paid" means money is collected.
     *
     * @param  array<string, string>  $notes
     */
    public function createOrder(int $amountPaise, string $receipt, array $notes = []): string
    {
        if ($amountPaise < 100) {
            throw new DomainException(__('Online payment needs an amount of at least ₹1.00.'));
        }

        $id = (string) $this->call(fn (PendingRequest $http) => $http->post('/orders', [
            'amount' => $amountPaise,
            'currency' => 'INR',
            'receipt' => mb_substr($receipt, 0, 40),
            'payment_capture' => 1,
            'notes' => $notes,
        ])->json('id', ''));

        if (! str_starts_with($id, 'order_')) {
            throw new DomainException(__('Razorpay did not return an order id.'));
        }

        return $id;
    }

    /** Checkout handler signature: HMAC-SHA256 of "order_id|payment_id" with the key secret. */
    public function verifyCheckoutSignature(string $orderId, string $paymentId, string $signature): bool
    {
        $secret = $this->settings->scanPrintGateway()['key_secret'];

        if ($secret === '' || $orderId === '' || $paymentId === '' || $signature === '') {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $orderId.'|'.$paymentId, $secret), strtolower(trim($signature)));
    }

    /** Webhook signature: HMAC-SHA256 of the raw body with the webhook secret (not the key secret). */
    public function verifyWebhookSignature(string $rawBody, string $signature): bool
    {
        $secret = $this->settings->scanPrintGateway()['webhook_secret'];

        if ($secret === '' || $signature === '') {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $rawBody, $secret), strtolower(trim($signature)));
    }

    /**
     * Payments made against an order.
     *
     * @return list<array<string, mixed>>
     */
    public function paymentsForOrder(string $orderId): array
    {
        $items = $this->call(fn (PendingRequest $http) => $http->get('/orders/'.rawurlencode($orderId).'/payments')->json('items', []));

        return is_array($items) ? array_values(array_filter($items, 'is_array')) : [];
    }

    /**
     * Full refund of a captured payment. Returns the refund id (rfnd_…).
     *
     * @param  array<string, string>  $notes
     */
    public function refund(string $paymentId, int $amountPaise, array $notes = []): string
    {
        $id = (string) $this->call(fn (PendingRequest $http) => $http->post('/payments/'.rawurlencode($paymentId).'/refund', [
            'amount' => $amountPaise,
            'speed' => 'normal',
            'notes' => $notes,
        ])->json('id', ''));

        if (! str_starts_with($id, 'rfnd_')) {
            throw new DomainException(__('Razorpay did not return a refund id.'));
        }

        return $id;
    }

    /** Credential check for the settings page: lists one order with the configured keys. */
    public function testCredentials(): void
    {
        $this->call(fn (PendingRequest $http) => $http->get('/orders', ['count' => 1])->json());
    }

    /** @param  Closure(PendingRequest): mixed  $callback */
    private function call(Closure $callback): mixed
    {
        $gateway = $this->settings->scanPrintGateway();

        if ($gateway['key_id'] === '' || $gateway['key_secret'] === '') {
            throw new DomainException(__('Online payment is not configured. Add the Razorpay keys in Settings → Scan & Print.'));
        }

        $http = Http::baseUrl(self::BASE_URL)
            ->withBasicAuth($gateway['key_id'], $gateway['key_secret'])
            ->acceptJson()
            ->timeout(15)
            ->connectTimeout(5);

        try {
            return $callback($http->throw());
        } catch (ConnectionException) {
            throw new DomainException(__('Could not reach Razorpay. Check the server internet connection and try again.'));
        } catch (RequestException $exception) {
            $description = (string) ($exception->response->json('error.description') ?? '');
            Log::warning('Razorpay request failed', ['status' => $exception->response->status(), 'description' => $description]);

            throw new DomainException($description !== ''
                ? __('Razorpay: :message', ['message' => $description])
                : __('Razorpay request failed (HTTP :status).', ['status' => $exception->response->status()]));
        }
    }
}

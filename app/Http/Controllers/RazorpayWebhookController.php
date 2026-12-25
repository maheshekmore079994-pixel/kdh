<?php

namespace App\Http\Controllers;

use App\Models\ScanPrintOrder;
use App\Services\Payments\RazorpayGateway;
use App\Services\ScanPrintWorkflow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Razorpay → KDH. Verifies the webhook signature against the raw body, then records captured payments for
 * Scan & Print orders. Every other event is acknowledged and ignored. Idempotent by payment id.
 */
class RazorpayWebhookController extends Controller
{
    public function __invoke(Request $request, RazorpayGateway $gateway, ScanPrintWorkflow $workflow): JsonResponse
    {
        $raw = (string) $request->getContent();

        if (! $gateway->webhookConfigured() || ! $gateway->verifyWebhookSignature($raw, (string) $request->header('X-Razorpay-Signature', ''))) {
            Log::warning('Razorpay webhook rejected: bad or missing signature', ['ip' => $request->ip()]);

            return response()->json(['ok' => false, 'error' => 'invalid signature'], 400);
        }

        $event = json_decode($raw, true);
        $name = is_array($event) ? (string) ($event['event'] ?? '') : '';
        $payment = is_array($event) ? ($event['payload']['payment']['entity'] ?? null) : null;

        if (! in_array($name, ['payment.captured', 'order.paid'], true) || ! is_array($payment)) {
            return response()->json(['ok' => true, 'handled' => false]);
        }

        $paymentId = (string) ($payment['id'] ?? '');
        $gatewayOrderId = (string) ($payment['order_id'] ?? '');
        $amount = (int) ($payment['amount'] ?? 0);
        $order = $gatewayOrderId !== '' ? ScanPrintOrder::query()->where('gateway_order_id', $gatewayOrderId)->first() : null;

        if (! $order || $paymentId === '' || ($payment['status'] ?? null) !== 'captured') {
            return response()->json(['ok' => true, 'handled' => false]);
        }

        $result = $workflow->confirmOnlinePayment($order, $paymentId, $gatewayOrderId, $amount, 'webhook:'.$name);

        return response()->json(['ok' => true, 'handled' => true, 'result' => $result]);
    }
}

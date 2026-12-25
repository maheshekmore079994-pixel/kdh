<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\PaymentMethod;
use App\Models\ScanPrintOrder;
use App\Models\ScanPrintPart;
use App\Models\User;
use App\Services\Payments\RazorpayGateway;
use App\Support\Money;
use App\Support\SystemActor;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ScanPrintWorkflow
{
    public function __construct(
        private readonly InvoiceService $invoices,
        private readonly PaymentService $payments,
        private readonly ScanPrintPricing $pricing,
        private readonly AuditService $audit,
        private readonly RazorpayGateway $gateway,
    ) {}

    public function transition(ScanPrintOrder $order, User $operator, string $action, ?string $reference = null, ?int $partId = null): void
    {
        DB::transaction(function () use ($order, $operator, $action, $reference, $partId): void {
            $locked = ScanPrintOrder::query()->lockForUpdate()->findOrFail($order->id);
            if ($locked->colour === 'mixed') {
                $this->transitionBatch($locked, $operator, $action, $reference, $partId);

                return;
            }
            $state = $locked->print_status;
            $changes = match ($action) {
                'pay' => $locked->available() && $state === 'queued' && $locked->payment_status === 'pending' && $locked->payment_method !== 'online'
                    ? $this->payment($locked, $operator->id, $reference) : null,
                'start' => $locked->available() && in_array($state, ['queued', 'failed'], true) && $locked->payment_status === 'paid'
                    && Storage::disk('private')->exists((string) $locked->path)
                    ? ['print_status' => 'printing', 'printing_by' => $operator->id, 'print_attempts' => $locked->print_attempts + 1] : null,
                'complete', 'fail' => $state === 'printing' && $locked->printing_by === $operator->id
                    ? ['print_status' => $action === 'complete' ? 'completed' : 'failed'] : null,
                'cancel' => in_array($state, ['queued', 'failed'], true) && $locked->payment_status === 'pending'
                    ? ['print_status' => 'cancelled'] : null,
                default => null,
            };

            if ($changes === null) {
                throw ValidationException::withMessages(['order' => 'This action is no longer available for the order. Refresh and check its status.']);
            }

            $locked->update($changes);
            $this->audit->log('scan-print.'.$action, $locked, [], [
                'payment_status' => $locked->payment_status,
                'print_status' => $locked->print_status,
                'print_attempts' => $locked->print_attempts,
                'invoice_id' => $locked->invoice_id,
            ]);
        });
    }

    /**
     * Multi-document ("mixed") orders: one payment for the whole order, then the parts are printed strictly in
     * order, each claimed/completed/failed on its own so a jam on part 2 never re-prints part 1.
     */
    private function transitionBatch(ScanPrintOrder $order, User $operator, string $action, ?string $reference, ?int $partId): void
    {
        $parts = $order->parts()->lockForUpdate()->get();
        $next = $parts->first(fn (ScanPrintPart $part): bool => $part->print_status !== 'completed');
        $valid = false;

        if ($action === 'pay' && $partId === null && $order->available() && $order->payment_status === 'pending' && $order->print_status === 'queued' && $order->payment_method !== 'online'
            && $parts->isNotEmpty() && $parts->every(fn (ScanPrintPart $part): bool => $part->path !== null && Storage::disk('private')->exists($part->path))) {
            $order->update($this->payment($order, $operator->id, $reference, $parts));
            $valid = true;
        } elseif ($action === 'cancel' && $partId === null && $order->payment_status === 'pending' && $order->print_status === 'queued') {
            $order->parts()->update(['print_status' => 'cancelled']);
            $order->update(['print_status' => 'cancelled']);
            $valid = true;
        } elseif ($next instanceof ScanPrintPart && $partId === $next->id && $order->payment_status === 'paid') {
            if ($action === 'start' && $order->available() && in_array($next->print_status, ['queued', 'failed'], true)
                && $next->print_attempt_id === null && $next->path !== null && Storage::disk('private')->exists($next->path)) {
                $next->update(['print_status' => 'printing', 'printing_by' => $operator->id, 'print_attempts' => $next->print_attempts + 1]);
                $order->update(['print_status' => 'printing', 'printing_by' => $operator->id, 'print_attempts' => $order->print_attempts + 1]);
                $valid = true;
            } elseif (in_array($action, ['complete', 'fail'], true) && $next->print_status === 'printing' && $next->printing_by === $operator->id) {
                $next->update(['print_status' => $action === 'complete' ? 'completed' : 'failed', 'printing_by' => null]);
                $allComplete = $parts->every(fn (ScanPrintPart $part): bool => $part->print_status === 'completed');
                $order->update(['print_status' => $action === 'fail' ? 'failed' : ($allComplete ? 'completed' : 'queued'), 'printing_by' => null]);
                $valid = true;
            }
        }

        if (! $valid) {
            throw ValidationException::withMessages(['order' => 'This action is no longer available. Check the payment and first unfinished print part.']);
        }

        $this->audit->log('scan-print.'.$action, $order, [], [
            'part_id' => $partId,
            'payment_status' => $order->payment_status,
            'print_status' => $order->print_status,
            'print_attempts' => $order->print_attempts,
            'invoice_id' => $order->invoice_id,
        ]);
    }

    /**
     * Confirming payment is a sale: it writes a paid walk-in invoice and a receipt, so Scan & Print money
     * shows in sales, receipts-by-method and the cashbook like any counter bill (rules 6 and 7).
     *
     * @param  Collection<int, ScanPrintPart>|null  $parts
     * @return array<string, mixed>
     */
    private function payment(ScanPrintOrder $order, int $paidBy, ?string $reference, $parts = null): array
    {
        $reference = match ($order->payment_method) {
            'upi' => strtoupper(trim((string) $reference)),
            'online' => trim((string) $reference),
            default => null,
        };

        if ($order->payment_method === 'upi' && (! preg_match('/^[A-Z0-9-]{6,100}$/D', (string) $reference)
            || ScanPrintOrder::query()->where('payment_reference', $reference)->exists())) {
            throw ValidationException::withMessages(['reference' => 'Enter a unique verified UPI transaction reference.']);
        }

        $method = PaymentMethod::query()->where('is_active', true)->where('code', $order->payment_method)->first();
        if (! $method) {
            throw ValidationException::withMessages(['order' => 'The '.strtoupper($order->payment_method).' payment method is not active. Enable it in Lists & categories first.']);
        }

        try {
            $invoice = $this->invoices->create([
                'notes' => 'Scan & Print #'.$order->id.($order->pickup_name ? ' · '.$order->pickup_name : ''),
                'apply_tax' => false,
            ], $this->invoiceLines($order, $parts));

            if (Money::cmp($invoice->total, number_format($order->amount_paise / 100, 2, '.', '')) !== 0) {
                throw new DomainException('Invoice total does not match the order amount.');
            }

            $this->payments->record($invoice, $invoice->total, $method->id, null, $reference, 'Scan & Print #'.$order->id);
            $invoice->refresh();
            $this->invoices->assertWalkInSettled($invoice);
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['order' => $e->getMessage()]);
        }

        return [
            'payment_status' => 'paid',
            'paid_by' => $paidBy,
            'paid_at' => now(),
            'payment_reference' => $reference,
            'invoice_id' => $invoice->id,
        ];
    }

    /**
     * Create (once) the Razorpay order the customer pays against. Called lazily from the status page so a
     * gateway outage shows a retryable message instead of blocking the upload itself.
     */
    public function ensureGatewayOrder(ScanPrintOrder $order): string
    {
        if ($order->gateway_order_id) {
            return $order->gateway_order_id;
        }

        if ($order->payment_method !== 'online' || $order->payment_status !== 'pending') {
            throw new DomainException(__('This order is not awaiting an online payment.'));
        }

        $gatewayOrderId = $this->gateway->createOrder($order->amount_paise, 'SP-'.$order->id, ['scan_print_order' => (string) $order->id]);

        // Two tabs may race; the first stored id wins and the spare Razorpay order simply never gets paid.
        ScanPrintOrder::query()->whereKey($order->id)->whereNull('gateway_order_id')->update(['gateway_order_id' => $gatewayOrderId]);
        $order->refresh();

        return (string) $order->gateway_order_id;
    }

    /**
     * Mark an online order paid from a verified gateway signal (checkout signature, webhook or reconciliation).
     * Idempotent: the same payment id is accepted once; a second different payment for the same order is only
     * logged so the operator can refund it from the Razorpay dashboard.
     *
     * @return 'paid'|'already_paid'|'ignored'
     */
    public function confirmOnlinePayment(ScanPrintOrder $order, string $paymentId, string $gatewayOrderId, int $amountPaise, string $source): string
    {
        return DB::transaction(function () use ($order, $paymentId, $gatewayOrderId, $amountPaise, $source): string {
            $locked = ScanPrintOrder::query()->lockForUpdate()->findOrFail($order->id);

            if ($locked->payment_status === 'paid' || $locked->payment_status === 'refunded') {
                if ($locked->payment_reference !== $paymentId) {
                    Log::warning('Scan & Print: second gateway payment for an order that is already paid', ['order' => $locked->id, 'payment' => $paymentId, 'source' => $source]);
                    $this->audit->log('scan-print.duplicate_payment', $locked, [], ['payment_id' => $paymentId, 'source' => $source]);
                }

                return 'already_paid';
            }

            if ($locked->payment_method !== 'online' || $locked->gateway_order_id !== $gatewayOrderId || $locked->amount_paise !== $amountPaise
                || $locked->print_status === 'cancelled' || ! str_starts_with($paymentId, 'pay_')) {
                Log::warning('Scan & Print: gateway payment did not match the order', ['order' => $locked->id, 'payment' => $paymentId, 'amount' => $amountPaise, 'source' => $source]);

                return 'ignored';
            }

            $actor = SystemActor::razorpay();
            $changes = SystemActor::runAs($actor, fn (): array => $this->payment($locked, $actor->id, $paymentId, $locked->colour === 'mixed' ? $locked->parts()->get() : null));
            $locked->update($changes + ['gateway_checked_at' => now()]);

            $this->audit->log('scan-print.paid_online', $locked, [], [
                'payment_id' => $paymentId,
                'gateway_order_id' => $gatewayOrderId,
                'amount_paise' => $amountPaise,
                'source' => $source,
                'invoice_id' => $locked->invoice_id,
            ]);

            return 'paid';
        });
    }

    /**
     * Ask Razorpay whether the order was paid (covers a closed browser or a lost webhook). Returns true when
     * the order is paid afterwards.
     */
    public function reconcileOnline(ScanPrintOrder $order): bool
    {
        $order->refresh();

        if ($order->payment_status === 'paid') {
            return true;
        }

        if ($order->payment_method !== 'online' || ! $order->gateway_order_id) {
            return false;
        }

        $paid = false;
        foreach ($this->gateway->paymentsForOrder($order->gateway_order_id) as $payment) {
            if (($payment['status'] ?? null) === 'captured' && is_string($payment['id'] ?? null)) {
                $paid = $this->confirmOnlinePayment($order, $payment['id'], (string) ($payment['order_id'] ?? ''), (int) ($payment['amount'] ?? 0), 'reconcile') !== 'ignored' || $paid;
            }
        }

        ScanPrintOrder::query()->whereKey($order->id)->update(['gateway_checked_at' => now()]);

        return $paid;
    }

    /**
     * Refund a paid online order that will not be printed (printer dead, customer changed their mind before
     * printing). Money goes back through Razorpay; the KDH receipt is reversed and the bill cancelled with the
     * reason, so reports never count it as income (rules 4, 6, 7).
     */
    public function refundOnline(ScanPrintOrder $order, User $operator, string $reason): void
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw ValidationException::withMessages(['reason' => __('Give a short reason for the refund (at least 5 characters).')]);
        }

        $order->refresh();
        if ($order->payment_method !== 'online' || $order->payment_status !== 'paid' || ! $order->payment_reference
            || ! in_array($order->print_status, ['queued', 'failed'], true)) {
            throw ValidationException::withMessages(['order' => __('Only paid online orders that have not been printed can be refunded here.')]);
        }

        try {
            $refundId = $this->gateway->refund($order->payment_reference, $order->amount_paise, ['scan_print_order' => (string) $order->id, 'reason' => mb_substr($reason, 0, 200)]);
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['order' => $e->getMessage()]);
        }

        try {
            DB::transaction(function () use ($order, $operator, $reason, $refundId): void {
                $locked = ScanPrintOrder::query()->lockForUpdate()->findOrFail($order->id);
                $invoice = $locked->invoice;

                if ($invoice) {
                    foreach ($invoice->payments()->whereNull('reversed_at')->get() as $payment) {
                        $this->payments->reverse($payment, 'Razorpay refund '.$refundId.': '.$reason);
                    }
                    $this->invoices->cancel($invoice->refresh(), 'Scan & Print refund '.$refundId.': '.$reason);
                }

                $locked->parts()->update(['print_status' => 'cancelled']);
                $locked->update([
                    'payment_status' => 'refunded',
                    'print_status' => 'cancelled',
                    'refund_reference' => $refundId,
                    'refunded_at' => now(),
                    'printing_by' => null,
                ]);

                $this->audit->log('scan-print.refunded', $locked, ['payment_status' => 'paid'], [
                    'payment_status' => 'refunded',
                    'refund_id' => $refundId,
                    'amount_paise' => $locked->amount_paise,
                    'by' => $operator->id,
                ], $reason);
            });
        } catch (DomainException $e) {
            Log::critical('Scan & Print: Razorpay refund issued but the KDH records could not be updated', ['order' => $order->id, 'refund' => $refundId, 'error' => $e->getMessage()]);

            throw ValidationException::withMessages(['order' => __('Refund :id was issued at Razorpay but the bill could not be reversed: :error', ['id' => $refundId, 'error' => $e->getMessage()])]);
        }
    }

    /**
     * One invoice line per print part (or one for a single-file order): quantity = pages × copies, unit "page",
     * unit price = the per-page rate snapshotted on the order/part.
     *
     * @param  Collection<int, ScanPrintPart>|null  $parts
     * @return list<array{type: string, service_id: int|null, description: string, quantity: string, unit: string, unit_price: string}>
     */
    private function invoiceLines(ScanPrintOrder $order, $parts): array
    {
        if ($order->colour !== 'mixed') {
            return [$this->line($order->colour, $order->last_page - $order->first_page + 1, $order->copies, $order->unit_paise, 'Scan & Print #'.$order->id)];
        }

        $lines = [];
        foreach ($parts ?? $order->parts()->get() as $part) {
            $lines[] = $this->line($part->colour, $part->pages, $part->copies, $part->unit_paise, 'Scan & Print #'.$order->id.' · document '.$part->position);
        }

        return $lines;
    }

    /** @return array{type: string, service_id: int|null, description: string, quantity: string, unit: string, unit_price: string} */
    private function line(string $colour, int $pages, int $copies, int $unitPaise, string $suffix): array
    {
        return [
            'type' => 'service',
            'service_id' => $this->pricing->serviceFor($colour)?->id,
            'description' => ($colour === 'colour' ? 'Colour printing' : 'Black & white printing').' ('.$suffix.')',
            'quantity' => (string) ($pages * $copies),
            'unit' => 'page',
            'unit_price' => number_format($unitPaise / 100, 2, '.', ''),
        ];
    }
}

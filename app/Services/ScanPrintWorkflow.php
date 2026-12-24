<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\PaymentMethod;
use App\Models\ScanPrintOrder;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ScanPrintWorkflow
{
    public function __construct(
        private readonly InvoiceService $invoices,
        private readonly PaymentService $payments,
        private readonly ScanPrintPricing $pricing,
        private readonly AuditService $audit,
    ) {}

    public function transition(ScanPrintOrder $order, User $operator, string $action, ?string $reference = null): void
    {
        DB::transaction(function () use ($order, $operator, $action, $reference): void {
            $locked = ScanPrintOrder::query()->lockForUpdate()->findOrFail($order->id);
            $state = $locked->print_status;
            $changes = match ($action) {
                'pay' => $locked->available() && $state === 'queued' && $locked->payment_status === 'pending'
                    ? $this->payment($locked, $operator, $reference) : null,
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
     * Confirming payment is a sale: it writes a paid walk-in invoice and a receipt, so Scan & Print money
     * shows in sales, receipts-by-method and the cashbook like any counter bill (rules 6 and 7).
     *
     * @return array<string, mixed>
     */
    private function payment(ScanPrintOrder $order, User $operator, ?string $reference): array
    {
        $reference = $order->payment_method === 'upi' ? strtoupper(trim((string) $reference)) : null;

        if ($order->payment_method === 'upi' && (! preg_match('/^[A-Z0-9-]{6,100}$/D', (string) $reference)
            || ScanPrintOrder::query()->where('payment_reference', $reference)->exists())) {
            throw ValidationException::withMessages(['reference' => 'Enter a unique verified UPI transaction reference.']);
        }

        $method = PaymentMethod::query()->where('is_active', true)->where('code', $order->payment_method)->first();
        if (! $method) {
            throw ValidationException::withMessages(['order' => 'The '.strtoupper($order->payment_method).' payment method is not active. Enable it in Lists & categories first.']);
        }

        $service = $this->pricing->serviceFor($order->colour);
        $pages = $order->last_page - $order->first_page + 1;
        $unitPrice = number_format($order->unit_paise / 100, 2, '.', '');

        try {
            $invoice = $this->invoices->create([
                'notes' => 'Scan & Print #'.$order->id.($order->pickup_name ? ' · '.$order->pickup_name : ''),
                'apply_tax' => false,
            ], [[
                'type' => 'service',
                'service_id' => $service?->id,
                'description' => ($order->colour === 'colour' ? 'Colour printing' : 'Black & white printing').' (Scan & Print #'.$order->id.')',
                'quantity' => (string) ($pages * $order->copies),
                'unit' => 'page',
                'unit_price' => $unitPrice,
            ]]);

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
            'paid_by' => $operator->id,
            'paid_at' => now(),
            'payment_reference' => $reference,
            'invoice_id' => $invoice->id,
        ];
    }
}

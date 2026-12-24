<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\PaymentMethod;
use App\Models\ScanPrintOrder;
use App\Models\ScanPrintPart;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Collection;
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
     * Multi-document ("mixed") orders: one payment for the whole order, then the parts are printed strictly in
     * order, each claimed/completed/failed on its own so a jam on part 2 never re-prints part 1.
     */
    private function transitionBatch(ScanPrintOrder $order, User $operator, string $action, ?string $reference, ?int $partId): void
    {
        $parts = $order->parts()->lockForUpdate()->get();
        $next = $parts->first(fn (ScanPrintPart $part): bool => $part->print_status !== 'completed');
        $valid = false;

        if ($action === 'pay' && $partId === null && $order->available() && $order->payment_status === 'pending' && $order->print_status === 'queued'
            && $parts->isNotEmpty() && $parts->every(fn (ScanPrintPart $part): bool => $part->path !== null && Storage::disk('private')->exists($part->path))) {
            $order->update($this->payment($order, $operator, $reference, $parts));
            $valid = true;
        } elseif ($action === 'cancel' && $partId === null && $order->payment_status === 'pending' && $order->print_status === 'queued') {
            $order->parts()->update(['print_status' => 'cancelled']);
            $order->update(['print_status' => 'cancelled']);
            $valid = true;
        } elseif ($next instanceof ScanPrintPart && $partId === $next->id && $order->payment_status === 'paid') {
            if ($action === 'start' && $order->available() && in_array($next->print_status, ['queued', 'failed'], true)
                && $next->path !== null && Storage::disk('private')->exists($next->path)) {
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
    private function payment(ScanPrintOrder $order, User $operator, ?string $reference, $parts = null): array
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
            'paid_by' => $operator->id,
            'paid_at' => now(),
            'payment_reference' => $reference,
            'invoice_id' => $invoice->id,
        ];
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

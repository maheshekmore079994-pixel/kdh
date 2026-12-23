<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\ServiceJob;

/**
 * Pre-filled WhatsApp texts the operator sends from their own phone/WhatsApp Web.
 * Nothing is sent automatically; the link only opens WhatsApp with the message ready.
 */
class ShareMessageService
{
    public function invoice(Invoice $invoice): string
    {
        $shop = $this->shop();
        $lines = [
            __(':shop – Bill :number', ['shop' => $shop, 'number' => $invoice->invoice_number]),
            __('Date: :date', ['date' => $invoice->invoice_date->format('d M Y')]),
        ];

        foreach ($invoice->items as $item) {
            $lines[] = '• '.$item->description.' × '.qty($item->quantity).' = '.money($item->line_total);
        }

        $lines[] = __('Total: :total', ['total' => money($invoice->total)]);
        if (bccomp($invoice->paid_amount, '0', 2) > 0) {
            $lines[] = __('Paid: :paid', ['paid' => money($invoice->paid_amount)]);
        }
        if (bccomp($invoice->balance_due, '0', 2) > 0) {
            $lines[] = __('Balance due: :due', ['due' => money($invoice->balance_due)]);
        }
        $lines[] = __('Thank you! – :shop', ['shop' => $shop]);

        return implode("\n", $lines);
    }

    public function invoiceUrl(Invoice $invoice): ?string
    {
        return whatsapp_link($invoice->customer?->mobile, $this->invoice($invoice));
    }

    public function jobReceived(ServiceJob $job): string
    {
        $shop = $this->shop();
        $text = __('Namaste :name, we have received your work ":title" (:number) at :shop.', [
            'name' => $job->customer?->name ?? '', 'title' => $job->title, 'number' => $job->job_number, 'shop' => $shop,
        ]);
        if ($job->expected_at) {
            $text .= ' '.__('Expected ready by :when.', ['when' => $job->expected_at->format('d M Y, h:i A')]);
        }

        return $text.' – '.$shop;
    }

    public function jobReady(ServiceJob $job): string
    {
        $shop = $this->shop();
        $text = __('Namaste :name, your work ":title" (:number) is ready for pickup at :shop.', [
            'name' => $job->customer?->name ?? '', 'title' => $job->title, 'number' => $job->job_number, 'shop' => $shop,
        ]);
        $due = $job->invoice && ! $job->invoice->isCancelled() ? $job->invoice->balance_due : null;
        if ($due !== null && bccomp($due, '0', 2) > 0) {
            $text .= ' '.__('Balance to pay: :due.', ['due' => money($due)]);
        }

        return $text.' – '.$shop;
    }

    public function jobUrl(ServiceJob $job, string $kind = 'ready'): ?string
    {
        return whatsapp_link($job->customer?->mobile, $kind === 'received' ? $this->jobReceived($job) : $this->jobReady($job));
    }

    private function shop(): string
    {
        return (string) setting('business.name', config('app.name'));
    }
}

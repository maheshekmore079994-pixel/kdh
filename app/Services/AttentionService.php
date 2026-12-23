<?php

namespace App\Services;

use App\Enums\EnquiryStatus;
use App\Enums\InvoiceStatus;
use App\Enums\JobStatus;
use App\Models\Enquiry;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\ScanPrintOrder;
use App\Models\ServiceJob;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Live "needs attention" counters and queue shown in the sidebar and on the dashboard.
 * Counts are computed once per request (registered as a singleton); callers decide what to
 * show based on the user's permissions.
 */
class AttentionService
{
    /** @var array<string, int>|null */
    private ?array $counts = null;

    /**
     * @return array{open_jobs: int, overdue_jobs: int, ready_jobs: int, scan_print_waiting: int, scan_print_unpaid: int, scan_print_to_print: int, new_enquiries: int, low_stock: int}
     */
    public function counts(): array
    {
        if ($this->counts !== null) {
            return $this->counts;
        }

        $openStatuses = [JobStatus::Pending->value, JobStatus::Processing->value];

        return $this->counts = [
            'open_jobs' => ServiceJob::query()->whereIn('status', $openStatuses)->count(),
            'overdue_jobs' => ServiceJob::query()->whereIn('status', $openStatuses)->whereNotNull('expected_at')->where('expected_at', '<', now())->count(),
            'ready_jobs' => ServiceJob::query()->where('status', JobStatus::Completed->value)->count(),
            'scan_print_waiting' => $this->activeScanPrintOrders()->count(),
            'scan_print_unpaid' => $this->activeScanPrintOrders()->where('payment_status', 'pending')->count(),
            'scan_print_to_print' => $this->activeScanPrintOrders()->where('payment_status', 'paid')->count(),
            'new_enquiries' => Enquiry::query()->where('status', EnquiryStatus::New->value)->count(),
            'low_stock' => Product::query()->lowStock()->count(),
        ];
    }

    /**
     * The operator's to-do list, most urgent first, filtered by what the user may see.
     *
     * @return Collection<int, array{kind: string, severity: string, title: string, subtitle: string, url: string, badge: string, badge_color: string, mobile: ?string, whatsapp: ?string, at: ?\DateTimeInterface, navigate: bool}>
     */
    public function queue(User $user, int $limit = 10): Collection
    {
        $items = collect();

        if ($user->can('jobs')) {
            $openStatuses = [JobStatus::Pending->value, JobStatus::Processing->value];

            ServiceJob::query()->with('customer')
                ->whereIn('status', $openStatuses)->whereNotNull('expected_at')->where('expected_at', '<', now())
                ->orderBy('expected_at')->limit($limit)->get()
                ->each(fn (ServiceJob $job) => $items->push([
                    'kind' => 'job_overdue', 'severity' => 'high',
                    'title' => $job->job_number.' · '.$job->title,
                    'subtitle' => __(':customer · promised :when', ['customer' => $job->customer?->name ?? '—', 'when' => $job->expected_at?->format('d M, h:i A')]),
                    'url' => route('jobs.show', $job), 'badge' => __('Overdue'), 'badge_color' => 'red',
                    'mobile' => $job->customer?->mobile, 'whatsapp' => null, 'at' => $job->expected_at, 'navigate' => true,
                ]));

            ServiceJob::query()->with('customer')
                ->where('status', JobStatus::Completed->value)
                ->orderBy('updated_at')->limit($limit)->get()
                ->each(fn (ServiceJob $job) => $items->push([
                    'kind' => 'job_ready', 'severity' => 'medium',
                    'title' => $job->job_number.' · '.$job->title,
                    'subtitle' => __(':customer · ready since :when', ['customer' => $job->customer?->name ?? '—', 'when' => $job->updated_at?->format('d M, h:i A')]),
                    'url' => route('jobs.show', $job), 'badge' => __('Ready for pickup'), 'badge_color' => 'green',
                    'mobile' => $job->customer?->mobile,
                    'whatsapp' => whatsapp_link($job->customer?->mobile, $this->jobReadyMessage($job)),
                    'at' => $job->updated_at, 'navigate' => true,
                ]));

            $this->activeScanPrintOrders()->orderBy('created_at')->limit($limit)->get()
                ->each(function (ScanPrintOrder $order) use ($items): void {
                    $paid = $order->payment_status === 'paid';
                    $items->push([
                        'kind' => $paid ? 'scan_print_print' : 'scan_print_collect', 'severity' => $paid ? 'high' : 'medium',
                        'title' => __('Scan & Print #:id', ['id' => $order->id]).($order->pickup_name ? ' · '.$order->pickup_name : ''),
                        'subtitle' => __(':pages pages × :copies · :colour · :amount', [
                            'pages' => $order->last_page - $order->first_page + 1, 'copies' => $order->copies,
                            'colour' => $order->colour === 'colour' ? __('Colour') : __('B&W'),
                            'amount' => money(number_format($order->amount_paise / 100, 2, '.', '')),
                        ]),
                        'url' => route('scan-print.index').'#order-'.$order->id,
                        'badge' => $paid ? ($order->print_status === 'failed' ? __('Retry print') : __('Print now')) : __('Collect payment'),
                        'badge_color' => $paid ? 'sky' : 'amber',
                        'mobile' => null, 'whatsapp' => null, 'at' => $order->created_at, 'navigate' => false,
                    ]);
                });
        }

        if ($user->can('billing')) {
            Invoice::query()->with('customer')
                ->whereIn('status', [InvoiceStatus::Unpaid->value, InvoiceStatus::Partial->value])
                ->where('balance_due', '>', 0)
                ->latest('invoice_date')->latest('id')->limit(5)->get()
                ->each(fn (Invoice $invoice) => $items->push([
                    'kind' => 'invoice_due', 'severity' => 'low',
                    'title' => $invoice->invoice_number.' · '.($invoice->customer?->name ?? __('Walk-in')),
                    'subtitle' => __('Billed :date · :paid received of :total', ['date' => $invoice->invoice_date->format('d M'), 'paid' => money($invoice->paid_amount), 'total' => money($invoice->total)]),
                    'url' => route('invoices.show', $invoice), 'badge' => __('Due :amount', ['amount' => money($invoice->balance_due)]), 'badge_color' => 'amber',
                    'mobile' => $invoice->customer?->mobile, 'whatsapp' => null, 'at' => $invoice->invoice_date, 'navigate' => true,
                ]));
        }

        if ($user->can('website')) {
            Enquiry::query()->where('status', EnquiryStatus::New->value)->latest('id')->limit(5)->get()
                ->each(fn (Enquiry $enquiry) => $items->push([
                    'kind' => 'enquiry', 'severity' => 'medium',
                    'title' => __('Enquiry from :name', ['name' => $enquiry->name]),
                    'subtitle' => str($enquiry->service_interest ?: $enquiry->message)->limit(70)->toString(),
                    'url' => route('enquiries.index'), 'badge' => __('New enquiry'), 'badge_color' => 'amber',
                    'mobile' => $enquiry->phone, 'whatsapp' => whatsapp_link($enquiry->phone), 'at' => $enquiry->created_at, 'navigate' => true,
                ]));
        }

        if ($user->can('inventory')) {
            Product::query()->lowStock()->orderByRaw('current_stock - reorder_level')->limit(3)->get()
                ->each(fn (Product $product) => $items->push([
                    'kind' => 'low_stock', 'severity' => 'low',
                    'title' => $product->name,
                    'subtitle' => __(':stock :unit left · reorder at :level', ['stock' => qty($product->current_stock), 'unit' => $product->unit, 'level' => qty($product->reorder_level)]),
                    'url' => route('products.show', $product), 'badge' => __('Low stock'), 'badge_color' => 'red',
                    'mobile' => null, 'whatsapp' => null, 'at' => null, 'navigate' => true,
                ]));
        }

        $rank = ['high' => 0, 'medium' => 1, 'low' => 2];

        return $items->sortBy(fn (array $item) => $rank[$item['severity']])->take($limit)->values();
    }

    public function jobReadyMessage(ServiceJob $job): string
    {
        $shop = (string) setting('business.name', config('app.name'));

        return __('Namaste :name, your work ":title" (:number) is ready for pickup at :shop. – :shop', [
            'name' => $job->customer?->name ?? '', 'title' => $job->title, 'number' => $job->job_number, 'shop' => $shop,
        ]);
    }

    public function forget(): void
    {
        $this->counts = null;
    }

    /** @return Builder<ScanPrintOrder> */
    private function activeScanPrintOrders(): Builder
    {
        return ScanPrintOrder::query()
            ->whereNull('purged_at')
            ->where('expires_at', '>', now())
            ->whereIn('print_status', ['queued', 'failed', 'printing']);
    }
}

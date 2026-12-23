<?php

namespace App\Services;

use App\Enums\EnquiryStatus;
use App\Enums\JobStatus;
use App\Models\Enquiry;
use App\Models\Product;
use App\Models\ScanPrintOrder;
use App\Models\ServiceJob;

/**
 * Live "needs attention" counters shown in the sidebar and on the dashboard.
 * Computed once per request (registered as a singleton); callers decide what to show
 * based on the user's permissions.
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

        $activeOrders = ScanPrintOrder::query()
            ->whereNull('purged_at')
            ->where('expires_at', '>', now())
            ->whereIn('print_status', ['queued', 'failed', 'printing']);

        return $this->counts = [
            'open_jobs' => ServiceJob::query()->whereIn('status', $openStatuses)->count(),
            'overdue_jobs' => ServiceJob::query()->whereIn('status', $openStatuses)->whereNotNull('expected_at')->where('expected_at', '<', now())->count(),
            'ready_jobs' => ServiceJob::query()->where('status', JobStatus::Completed->value)->count(),
            'scan_print_waiting' => (clone $activeOrders)->count(),
            'scan_print_unpaid' => (clone $activeOrders)->where('payment_status', 'pending')->where('print_status', 'queued')->count(),
            'scan_print_to_print' => (clone $activeOrders)->where('payment_status', 'paid')->count(),
            'new_enquiries' => Enquiry::query()->where('status', EnquiryStatus::New->value)->count(),
            'low_stock' => Product::query()->lowStock()->count(),
        ];
    }

    public function forget(): void
    {
        $this->counts = null;
    }
}

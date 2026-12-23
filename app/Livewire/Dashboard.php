<?php

namespace App\Livewire;

use App\Services\AttentionService;
use App\Services\ReportService;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Dashboard')]
class Dashboard extends Component
{
    #[Url]
    public string $period = 'today';

    #[Url]
    public ?string $from = null;

    #[Url]
    public ?string $to = null;

    public function render(ReportService $reports, AttentionService $attention): View
    {
        [$start, $end] = ReportService::resolveRange($this->period, $this->from, $this->to);
        $user = auth()->user();

        $canReports = $user->can('reports');
        $canBilling = $user->can('billing');
        $canJobs = $user->can('jobs');
        $canExpenses = $user->can('expenses');
        $canInventory = $user->can('inventory');

        $receipts = $canReports || $canBilling
            ? $reports->receiptsByMethod($start, $end)
            : null;

        $receiptBreakdown = $receipts ? $this->receiptBreakdown($receipts['methods']) : null;

        return view('livewire.dashboard', [
            'start' => $start,
            'end' => $end,
            'greeting' => $this->greeting(),
            'firstName' => str($user->name)->before(' ')->toString(),
            'queue' => $attention->queue($user, 10),
            'counts' => $attention->counts(),
            'sales' => $canReports || $canBilling ? $reports->salesSummary($start, $end) : null,
            'receipts' => $receipts,
            'receiptBreakdown' => $receiptBreakdown,
            'expenses' => $canReports || $canExpenses ? $reports->expensesTotal($start, $end) : null,
            'profit' => $canReports ? $reports->profitEstimate($start, $end) : null,
            'jobs' => $canJobs ? $reports->jobStats($start, $end) : null,
            'dues' => $canReports || $canBilling ? $reports->customerDuesTotal() : null,
            'lowStock' => $canInventory ? $reports->lowStockProducts((int) setting('app.low_stock_dashboard_limit', 5)) : collect(),
            'lowStockCount' => $canInventory ? $reports->lowStockCount() : 0,
            'activity' => $canBilling ? $reports->recentActivity(8, includeExpenses: $canExpenses) : collect(),
            'canReports' => $canReports,
            'canBilling' => $canBilling,
            'canJobs' => $canJobs,
            'canExpenses' => $canExpenses,
            'canInventory' => $canInventory,
        ]);
    }

    private function greeting(): string
    {
        $hour = (int) now()->format('G');

        return match (true) {
            $hour < 12 => __('Good morning'),
            $hour < 17 => __('Good afternoon'),
            default => __('Good evening'),
        };
    }

    /**
     * @param  list<array{name: string, type: string, amount: numeric-string, count: int}>  $methods
     * @return array{cash: numeric-string, upi: numeric-string, bank: numeric-string, other: numeric-string, cash_count: int, upi_count: int}
     */
    private function receiptBreakdown(array $methods): array
    {
        $totals = [
            'cash' => '0.00',
            'upi' => '0.00',
            'bank' => '0.00',
            'other' => '0.00',
            'cash_count' => 0,
            'upi_count' => 0,
        ];

        foreach ($methods as $method) {
            $type = in_array($method['type'], ['cash', 'upi', 'bank', 'other'], true)
                ? $method['type']
                : 'other';

            $totals[$type] = Money::add($totals[$type], $method['amount']);

            if ($type === 'cash') {
                $totals['cash_count'] += $method['count'];
            }

            if ($type === 'upi') {
                $totals['upi_count'] += $method['count'];
            }
        }

        return $totals;
    }
}

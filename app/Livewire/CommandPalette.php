<?php

namespace App\Livewire;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\ServiceJob;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Component;

/**
 * Global search (Ctrl+K): type a mobile number, name, job number or bill number and jump
 * straight to the record. Results are filtered by the user's module permissions.
 */
class CommandPalette extends Component
{
    public string $q = '';

    /** @return list<array{label: string, route: string, icon: string, gate: ?string, keywords: string}> */
    public static function pages(): array
    {
        return [
            ['label' => __('Dashboard'), 'route' => 'dashboard', 'icon' => 'squares-2x2', 'gate' => null, 'keywords' => 'home today'],
            ['label' => __('New bill'), 'route' => 'pos', 'icon' => 'banknotes', 'gate' => 'billing', 'keywords' => 'pos sale invoice counter'],
            ['label' => __('New job'), 'route' => 'jobs.create', 'icon' => 'plus-circle', 'gate' => 'jobs', 'keywords' => 'work order'],
            ['label' => __('Jobs'), 'route' => 'jobs.index', 'icon' => 'briefcase', 'gate' => 'jobs', 'keywords' => 'pending pickup'],
            ['label' => __('Scan & Print'), 'route' => 'scan-print.index', 'icon' => 'printer', 'gate' => 'jobs', 'keywords' => 'upload qr print orders'],
            ['label' => __('Customers'), 'route' => 'customers.index', 'icon' => 'users', 'gate' => 'customers', 'keywords' => 'mobile dues'],
            ['label' => __('Invoices'), 'route' => 'invoices.index', 'icon' => 'document-text', 'gate' => 'billing', 'keywords' => 'bills'],
            ['label' => __('Payments'), 'route' => 'payments.index', 'icon' => 'currency-rupee', 'gate' => 'billing', 'keywords' => 'receipts cash upi'],
            ['label' => __('Expenses'), 'route' => 'expenses.index', 'icon' => 'receipt-percent', 'gate' => 'expenses', 'keywords' => 'costs'],
            ['label' => __('Products'), 'route' => 'products.index', 'icon' => 'cube', 'gate' => 'inventory', 'keywords' => 'stock paper toner'],
            ['label' => __('Purchases'), 'route' => 'purchases.index', 'icon' => 'shopping-cart', 'gate' => 'purchases', 'keywords' => 'supplier'],
            ['label' => __('Suppliers'), 'route' => 'suppliers.index', 'icon' => 'truck', 'gate' => 'purchases', 'keywords' => 'vendor'],
            ['label' => __('Reports'), 'route' => 'reports.index', 'icon' => 'chart-bar', 'gate' => 'reports', 'keywords' => 'cashbook profit sales'],
            ['label' => __('Daily cashbook'), 'route' => 'reports.show', 'params' => ['report' => 'cashbook'], 'icon' => 'banknotes', 'gate' => 'reports', 'keywords' => 'cash drawer day'],
            ['label' => __('Service Help'), 'route' => 'knowledge.index', 'icon' => 'book-open', 'gate' => null, 'keywords' => 'guide documents portal'],
            ['label' => __('Rate card'), 'route' => 'rate-card', 'icon' => 'currency-rupee', 'gate' => null, 'keywords' => 'price list rates quote'],
            ['label' => __('Operator Tools'), 'route' => 'tools.index', 'icon' => 'wrench-screwdriver', 'gate' => null, 'keywords' => 'photo pdf qr image'],
            ['label' => __('Photo Print Studio'), 'route' => 'tools.photo-studio', 'icon' => 'camera', 'gate' => null, 'keywords' => 'passport photo'],
            ['label' => __('PDF Toolkit'), 'route' => 'tools.pdf-toolkit', 'icon' => 'document-duplicate', 'gate' => null, 'keywords' => 'merge split'],
            ['label' => __('QR & Barcode Studio'), 'route' => 'tools.qr-barcode-studio', 'icon' => 'qr-code', 'gate' => null, 'keywords' => 'label'],
            ['label' => __('Print cost calculator'), 'route' => 'tools.calculator', 'icon' => 'calculator', 'gate' => null, 'keywords' => 'margin'],
            ['label' => __('PDF Compressor'), 'route' => 'tools.pdf-compressor', 'icon' => 'arrow-down-on-square-stack', 'gate' => null, 'keywords' => 'reduce size kb upload limit'],
            ['label' => __('Cash drawer counter'), 'route' => 'tools.cash-counter', 'icon' => 'banknotes', 'gate' => null, 'keywords' => 'closing tally notes coins denomination'],
            ['label' => __('Age & date calculator'), 'route' => 'tools.date-calculator', 'icon' => 'calendar-days', 'gate' => null, 'keywords' => 'age as on days between dob'],
            ['label' => __('Enquiries'), 'route' => 'enquiries.index', 'icon' => 'inbox', 'gate' => 'website', 'keywords' => 'website messages'],
            ['label' => __('Services & prices'), 'route' => 'config.catalogue', 'icon' => 'clipboard-document-list', 'gate' => 'settings', 'keywords' => 'catalogue rate'],
            ['label' => __('Business details'), 'route' => 'config.business', 'icon' => 'building-storefront', 'gate' => 'settings', 'keywords' => 'address hours gst'],
            ['label' => __('Billing & tax'), 'route' => 'config.billing', 'icon' => 'cog-6-tooth', 'gate' => 'settings', 'keywords' => 'prefix receipt'],
            ['label' => __('Documents & backups'), 'route' => 'config.documents', 'icon' => 'circle-stack', 'gate' => 'settings', 'keywords' => 'backup'],
            ['label' => __('Scan & Print settings'), 'route' => 'config.scan-print', 'icon' => 'printer', 'gate' => 'settings', 'keywords' => 'upi upload qr enable'],
            ['label' => __('Audit log'), 'route' => 'config.audit', 'icon' => 'shield-check', 'gate' => 'settings', 'keywords' => 'history'],
            ['label' => __('Users'), 'route' => 'users.index', 'icon' => 'user-group', 'gate' => 'users', 'keywords' => 'staff permissions'],
            ['label' => __('My account'), 'route' => 'profile.edit', 'icon' => 'cog', 'gate' => null, 'keywords' => 'password 2fa theme'],
        ];
    }

    public function render(): View
    {
        $user = auth()->user();
        $q = trim($this->q);
        $data = [
            'q' => $q,
            'customers' => collect(),
            'jobs' => collect(),
            'invoices' => collect(),
            'services' => collect(),
            'pages' => collect(),
            'canAddCustomer' => false,
        ];

        if ($user instanceof User && $q !== '') {
            $data = array_replace($data, $this->search($user, $q));
        }

        return view('livewire.command-palette', $data);
    }

    /** @return array<string, mixed> */
    private function search(User $user, string $q): array
    {
        $seesCustomers = $user->can('customers') || $user->can('billing') || $user->can('jobs');
        $digits = preg_replace('/\D/', '', $q) ?? '';
        $customers = collect();

        if ($seesCustomers) {
            $customers = Customer::query()->search($q)->orderBy('name')->limit(5)->get()
                ->map(fn (Customer $c) => ['model' => $c, 'due' => $c->outstandingDue()]);
        }

        $pages = collect(self::pages())
            ->filter(fn (array $p) => ($p['gate'] === null || $user->can($p['gate']))
                && str_contains(mb_strtolower($p['label'].' '.$p['keywords']), mb_strtolower($q)))
            ->take(6)
            ->values();

        return [
            'customers' => $customers,
            'jobs' => $user->can('jobs')
                ? ServiceJob::query()->with('customer')->search($q)
                    ->orderByRaw("CASE status WHEN 'pending' THEN 0 WHEN 'processing' THEN 1 WHEN 'completed' THEN 2 ELSE 3 END")
                    ->latest('received_at')->limit(5)->get()
                : collect(),
            'invoices' => $user->can('billing')
                ? Invoice::query()->with('customer')->search($q)->latest('invoice_date')->latest('id')->limit(4)->get()
                : collect(),
            'services' => $user->can('billing') && strlen($digits) < 6
                ? Service::query()->active()->with(['variants' => fn ($v) => $v->where('is_active', true)])->search($q)->orderBy('sort_order')->limit(5)->get()
                : collect(),
            'pages' => $pages,
            'canAddCustomer' => $seesCustomers && $user->can('customers') && preg_match('/^[6-9]\d{9}$/', $digits) === 1 && $customers->isEmpty(),
        ];
    }

    /** @param  Collection<int, mixed>  $items */
    public static function any(Collection ...$items): bool
    {
        foreach ($items as $collection) {
            if ($collection->isNotEmpty()) {
                return true;
            }
        }

        return false;
    }
}

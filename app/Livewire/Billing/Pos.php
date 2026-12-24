<?php

namespace App\Livewire\Billing;

use App\Exceptions\DomainException;
use App\Models\Customer;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceJob;
use App\Services\InvoiceService;
use App\Services\PaymentService;
use App\Services\SettingsService;
use App\Support\Money;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('New bill')]
class Pos extends Component
{
    public ?int $customerId = null;

    public string $search = '';

    public ?int $serviceCategoryId = null;

    /** @var list<array{type: string, service_id: int|null, service_variant_id: int|null, product_id: int|null, description: string, quantity: string, unit: string, unit_price: string, discount_amount: string}> */
    public array $lines = [];

    public string $discount = '';

    public string $notes = '';

    public bool $applyTax = false;

    /**
     * Fast counter modes:
     * cash / upi = full payment
     * credit = no payment now, customer required
     * manual = partial/other payment using the advanced fields
     */
    public string $paymentMode = 'cash';

    public string $paymentAmount = '';

    public ?int $paymentMethodId = null;

    public string $paymentReference = '';

    public function mount(SettingsService $settings): void
    {
        Gate::authorize('billing');

        $this->customerId = request()->integer('customer') ?: null;
        $this->applyTax = $settings->taxEnabled();

        $cashId = PaymentMethod::query()
            ->where('is_active', true)
            ->where('code', 'cash')
            ->value('id');

        $this->paymentMethodId = $cashId ?: PaymentMethod::query()->active()->value('id');
        $this->paymentMode = $cashId ? 'cash' : 'manual';

        $serviceId = request()->integer('service');
        if ($serviceId) {
            $service = Service::query()
                ->active()
                ->with(['variants' => fn ($query) => $query->where('is_active', true)])
                ->find($serviceId);
            $variantId = request()->integer('variant');

            if ($service && $variantId && $service->variants->contains('id', $variantId)) {
                $this->addService($service->id, $variantId);
            } elseif ($service && ! $variantId && ($service->default_price !== null || $service->variants->isEmpty())) {
                $this->addService($service->id);
            }
        }
    }

    public function selectCategory(?int $categoryId): void
    {
        $this->serviceCategoryId = $categoryId;
        $this->search = '';
    }

    public function addService(int $serviceId, ?int $variantId = null): void
    {
        $service = Service::query()->with('variants')->findOrFail($serviceId);
        $variant = $variantId ? $service->variants->firstWhere('id', $variantId) : null;
        $price = $variant->unit_price ?? $service->default_price;
        $increment = $variant ? qty($variant->min_quantity) : '1';

        foreach ($this->lines as $i => $line) {
            if (
                $line['type'] === 'service'
                && $line['service_id'] === $service->id
                && $line['service_variant_id'] === $variant?->id
            ) {
                $this->lines[$i]['quantity'] = qty(bcadd(
                    number_format((float) ($line['quantity'] ?: 0), 3, '.', ''),
                    number_format((float) $increment, 3, '.', ''),
                    3,
                ));
                $this->search = '';

                return;
            }
        }

        $this->lines[] = [
            'type' => 'service',
            'service_id' => $service->id,
            'service_variant_id' => $variant?->id,
            'product_id' => null,
            'description' => $service->name.($variant ? ' – '.$variant->name : ''),
            'quantity' => $increment,
            'unit' => $service->unit,
            'unit_price' => $price === null ? '' : (string) $price,
            'discount_amount' => '',
        ];
        $this->search = '';
    }

    public function addProduct(int $productId): void
    {
        $product = Product::query()->findOrFail($productId);

        foreach ($this->lines as $i => $line) {
            if ($line['type'] === 'product' && $line['product_id'] === $product->id) {
                $this->lines[$i]['quantity'] = qty(bcadd(
                    number_format((float) $line['quantity'], 3, '.', ''),
                    '1',
                    3,
                ));
                $this->search = '';

                return;
            }
        }

        $this->lines[] = [
            'type' => 'product',
            'service_id' => null,
            'service_variant_id' => null,
            'product_id' => $product->id,
            'description' => $product->name,
            'quantity' => '1',
            'unit' => $product->unit,
            'unit_price' => $product->selling_price === null ? '' : (string) $product->selling_price,
            'discount_amount' => '',
        ];
        $this->search = '';
    }

    public function addCustomLine(): void
    {
        $this->lines[] = [
            'type' => 'service',
            'service_id' => null,
            'service_variant_id' => null,
            'product_id' => null,
            'description' => '',
            'quantity' => '1',
            'unit' => 'pcs',
            'unit_price' => '',
            'discount_amount' => '',
        ];
    }

    public function increaseQuantity(int $index): void
    {
        if (! isset($this->lines[$index])) {
            return;
        }

        $this->lines[$index]['quantity'] = qty(bcadd(
            number_format((float) ($this->lines[$index]['quantity'] ?: 0), 3, '.', ''),
            '1',
            3,
        ));
    }

    public function decreaseQuantity(int $index): void
    {
        if (! isset($this->lines[$index])) {
            return;
        }

        $current = (float) ($this->lines[$index]['quantity'] ?: 0);
        if ($current <= 1) {
            $this->lines[$index]['quantity'] = '1';

            return;
        }

        $this->lines[$index]['quantity'] = qty(bcsub(
            number_format($current, 3, '.', ''),
            '1',
            3,
        ));
    }

    public function removeLine(int $index): void
    {
        array_splice($this->lines, $index, 1);
    }

    public function lineTotal(int $index): string
    {
        if (! isset($this->lines[$index])) {
            return '0.00';
        }

        $line = $this->lines[$index];

        return Money::sub(
            Money::mul((float) ($line['quantity'] ?: 0), (float) ($line['unit_price'] ?: 0)),
            (float) ($line['discount_amount'] ?: 0),
        );
    }

    public function choosePaymentMode(string $mode): void
    {
        if (! in_array($mode, ['cash', 'upi', 'credit', 'manual'], true)) {
            return;
        }

        if (in_array($mode, ['cash', 'upi'], true)) {
            $method = PaymentMethod::query()
                ->where('is_active', true)
                ->where('code', $mode)
                ->first();

            if (! $method) {
                Flux::toast(variant: 'danger', text: __(':method payment is not active.', ['method' => strtoupper($mode)]));

                return;
            }

            $this->paymentMethodId = $method->id;
            $this->paymentAmount = $this->totals()['total'];
        } elseif ($mode === 'credit') {
            $this->paymentMethodId = null;
            $this->paymentAmount = '';
        } else {
            $this->paymentMethodId ??= PaymentMethod::query()->active()->value('id');
        }

        $this->paymentMode = $mode;
        $this->resetErrorBag(['customerId', 'paymentAmount', 'paymentMethodId']);
    }

    public function payFull(): void
    {
        $this->paymentMode = 'manual';
        $this->paymentAmount = $this->totals()['total'];
        $this->paymentMethodId ??= PaymentMethod::query()->active()->value('id');
    }

    /** @return array{subtotal: string, discount: string, tax: string, total: string, tax_rate: ?string} */
    public function totals(): array
    {
        $subtotal = '0.00';

        foreach ($this->lines as $line) {
            $gross = Money::mul((float) ($line['quantity'] ?: 0), (float) ($line['unit_price'] ?: 0));
            $subtotal = Money::add($subtotal, Money::sub($gross, (float) ($line['discount_amount'] ?: 0)));
        }

        $discount = Money::of((float) ($this->discount ?: 0));
        $taxable = Money::max(Money::sub($subtotal, $discount), '0.00');
        $rate = $this->applyTax && app(SettingsService::class)->taxEnabled()
            ? (string) setting('tax.rate')
            : null;
        $tax = $rate !== null ? Money::percent($taxable, $rate) : '0.00';

        return [
            'subtotal' => $subtotal,
            'discount' => $discount,
            'tax' => $tax,
            'total' => Money::add($taxable, $tax),
            'tax_rate' => $rate,
        ];
    }

    public function save(InvoiceService $invoices, PaymentService $payments): void
    {
        $this->persistBill($invoices, $payments, true);
    }

    public function saveOnly(InvoiceService $invoices, PaymentService $payments): void
    {
        $this->persistBill($invoices, $payments, false);
    }

    private function persistBill(InvoiceService $invoices, PaymentService $payments, bool $print): void
    {
        Gate::authorize('billing');

        $customerRules = $this->paymentMode === 'credit'
            ? ['required', 'exists:customers,id']
            : ['nullable', 'exists:customers,id'];

        $this->validate([
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.description' => ['required', 'string', 'max:255'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0'],
            'lines.*.unit_price' => ['required', 'numeric', 'min:0'],
            'lines.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'paymentMode' => ['required', Rule::in(['cash', 'upi', 'credit', 'manual'])],
            'paymentAmount' => $this->paymentMode === 'manual'
                ? ['nullable', 'numeric', 'min:0']
                : ['nullable'],
            'paymentMethodId' => $this->paymentMode === 'manual'
                ? ['required_with:paymentAmount', 'nullable', 'exists:payment_methods,id']
                : ['nullable', 'exists:payment_methods,id'],
            'customerId' => $customerRules,
        ], [
            'lines.required' => __('Add at least one item to the bill.'),
            'lines.*.unit_price.required' => __('Enter a price for every item.'),
            'lines.*.description.required' => __('Describe every item.'),
            'customerId.required' => __('Select a customer before saving a due / credit bill.'),
        ]);

        if (in_array($this->paymentMode, ['cash', 'upi'], true)) {
            $method = PaymentMethod::query()
                ->where('is_active', true)
                ->where('code', $this->paymentMode)
                ->first();

            if (! $method) {
                $this->addError('paymentMethodId', __('Selected payment method is not active.'));

                return;
            }

            $this->paymentMethodId = $method->id;
        }

        try {
            $invoice = DB::transaction(function () use ($invoices, $payments) {
                $invoice = $invoices->create([
                    'customer_id' => $this->customerId,
                    'discount_amount' => $this->discount ?: 0,
                    'notes' => $this->notes ?: null,
                    'apply_tax' => $this->applyTax,
                ], $this->lines);

                $amount = match ($this->paymentMode) {
                    'cash', 'upi' => $invoice->total,
                    'credit' => '0.00',
                    default => Money::of((float) ($this->paymentAmount ?: 0)),
                };

                if (Money::cmp($amount, 0) > 0) {
                    $payments->record(
                        $invoice,
                        $amount,
                        (int) $this->paymentMethodId,
                        null,
                        $this->paymentReference ?: null,
                    );
                }

                $invoice->refresh();
                $invoices->assertWalkInSettled($invoice);

                return $invoice;
            });
        } catch (DomainException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }

        Flux::toast(variant: 'success', text: __('Bill :n saved.', ['n' => $invoice->invoice_number]));

        $params = ['invoice' => $invoice];
        if ($print) {
            $params['print'] = setting('invoice.default_print', 'receipt');
        }

        $this->redirectRoute('invoices.show', $params, navigate: true);
    }

    /**
     * Who is at the counter: dues and recent work for the selected customer, so the operator can
     * mention pending balances or pick up an earlier job without leaving the bill.
     *
     * @return array{customer: Customer, due: string, last_visit: ?Carbon, jobs: Collection<int, ServiceJob>}|null
     */
    private function customerContext(): ?array
    {
        if (! $this->customerId) {
            return null;
        }

        $customer = Customer::query()->find($this->customerId);
        if (! $customer) {
            return null;
        }

        return [
            'customer' => $customer,
            'due' => $customer->outstandingDue(),
            'last_visit' => $customer->invoices()->max('invoice_date') ? Carbon::parse($customer->invoices()->max('invoice_date')) : null,
            'jobs' => $customer->jobs()->whereIn('status', ['pending', 'processing', 'completed'])->latest('received_at')->limit(3)->get(),
        ];
    }

    public function render(): View
    {
        $term = trim($this->search);

        $services = Service::query()
            ->active()
            ->with(['variants' => fn ($q) => $q->where('is_active', true)])
            ->when(
                $term !== '',
                fn ($q) => $q->search($term),
                fn ($q) => $q
                    ->when(
                        $this->serviceCategoryId,
                        fn ($categoryQuery) => $categoryQuery->where('service_category_id', $this->serviceCategoryId),
                        fn ($popularQuery) => $popularQuery->where(fn ($priced) => $priced
                            ->whereNotNull('default_price')
                            ->orWhereHas('variants', fn ($variants) => $variants->where('is_active', true))),
                    ),
            )
            ->orderBy('sort_order')
            ->orderBy('name')
            ->limit($term !== '' ? 20 : ($this->serviceCategoryId ? 30 : 12))
            ->get();

        if ($term === '' && $this->serviceCategoryId) {
            $services = $services->sort(function (Service $left, Service $right): int {
                $leftManual = $left->default_price === null && $left->variants->isEmpty();
                $rightManual = $right->default_price === null && $right->variants->isEmpty();

                if ($leftManual !== $rightManual) {
                    return $leftManual <=> $rightManual;
                }

                $sort = $left->sort_order <=> $right->sort_order;

                return $sort !== 0 ? $sort : strcasecmp($left->name, $right->name);
            })->values();
        }

        $products = Product::query()
            ->where('is_active', true)
            ->where('is_sellable', true)
            ->when($term !== '', fn ($q) => $q->search($term))
            ->orderBy('name')
            ->limit($term === '' ? 8 : 20)
            ->get();

        $categories = ServiceCategory::query()
            ->active()
            ->whereHas('services', fn ($q) => $q->where('is_active', true))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $totals = $this->totals();
        $effectivePayment = match ($this->paymentMode) {
            'cash', 'upi' => $totals['total'],
            'credit' => '0.00',
            default => Money::of((float) ($this->paymentAmount ?: 0)),
        };

        return view('livewire.billing.pos', [
            'services' => $services,
            'products' => $products,
            'categories' => $categories,
            'methods' => PaymentMethod::query()->active()->get(),
            'totals' => $totals,
            'effectivePayment' => $effectivePayment,
            'balance' => Money::max(Money::sub($totals['total'], (float) $effectivePayment), '0.00'),
            'taxEnabled' => app(SettingsService::class)->taxEnabled(),
            'who' => $this->customerContext(),
        ]);
    }
}

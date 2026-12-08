<div x-data="{ more: false }" class="space-y-5">
    <x-page-header :title="__('New bill')" :subtitle="__('Pick a service → adjust quantity → choose payment → save & print.')">
        <flux:button :href="route('invoices.index')" size="sm" variant="ghost" icon="document-text" wire:navigate>{{ __('Invoices') }}</flux:button>
        <flux:button :href="route('customers.index')" size="sm" variant="ghost" icon="users" wire:navigate>{{ __('Customers') }}</flux:button>
    </x-page-header>

    <div class="grid gap-5 xl:grid-cols-5">
        {{-- Fast catalogue --}}
        <section class="xl:col-span-2">
            <div class="rounded-2xl border border-zinc-200 bg-white p-4 shadow-sm dark:border-zinc-700 dark:bg-zinc-800 xl:sticky xl:top-4">
                <flux:input
                    wire:model.live.debounce.200ms="search"
                    icon="magnifying-glass"
                    :placeholder="__('Search service or product…')"
                    autofocus
                    autocomplete="off"
                />

                @if($categories->isNotEmpty() && !$search)
                    <div class="mt-3 flex gap-2 overflow-x-auto pb-1">
                        <button type="button"
                                wire:click="selectCategory(null)"
                                class="shrink-0 rounded-full border px-3 py-1.5 text-xs font-semibold transition {{ $serviceCategoryId === null ? 'border-zinc-900 bg-zinc-900 text-white dark:border-white dark:bg-white dark:text-zinc-900' : 'border-zinc-200 bg-zinc-50 text-zinc-600 hover:border-zinc-400 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300' }}">
                            {{ __('Popular') }}
                        </button>
                        @foreach($categories as $category)
                            <button type="button"
                                    wire:click="selectCategory({{ $category->id }})"
                                    class="shrink-0 rounded-full border px-3 py-1.5 text-xs font-semibold transition {{ $serviceCategoryId === $category->id ? 'border-zinc-900 bg-zinc-900 text-white dark:border-white dark:bg-white dark:text-zinc-900' : 'border-zinc-200 bg-zinc-50 text-zinc-600 hover:border-zinc-400 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300' }}">
                                {{ $category->name }}
                            </button>
                        @endforeach
                    </div>
                @endif

                <div class="mt-4 max-h-[68vh] space-y-4 overflow-y-auto pr-1">
                    @if($services->isNotEmpty())
                        <div>
                            <div class="mb-2 text-[10px] font-semibold uppercase tracking-[0.16em] text-zinc-400">
                                {{ $search ? __('Matching services') : __('Quick services') }}
                            </div>

                            <div class="grid gap-2 sm:grid-cols-2">
                                @foreach($services as $service)
                                    @if($service->variants->isEmpty())
                                        <button type="button"
                                                wire:click="addService({{ $service->id }})"
                                                class="group rounded-xl border border-zinc-200 bg-white px-3.5 py-3 text-start transition hover:-translate-y-0.5 hover:border-[#D4A017] hover:bg-amber-50/60 dark:border-zinc-700 dark:bg-zinc-900 dark:hover:border-[#D4A017] dark:hover:bg-zinc-800">
                                            <div class="font-semibold text-zinc-900 dark:text-white">{{ $service->name }}</div>
                                            <div class="mt-1 text-xs text-zinc-500">
                                                {{ $service->default_price !== null ? money($service->default_price).' / '.$service->unit : __('Price at billing') }}
                                            </div>
                                        </button>
                                    @else
                                        @foreach($service->variants as $variant)
                                            <button type="button"
                                                    wire:click="addService({{ $service->id }}, {{ $variant->id }})"
                                                    class="group rounded-xl border border-zinc-200 bg-white px-3.5 py-3 text-start transition hover:-translate-y-0.5 hover:border-[#D4A017] hover:bg-amber-50/60 dark:border-zinc-700 dark:bg-zinc-900 dark:hover:border-[#D4A017] dark:hover:bg-zinc-800">
                                                <div class="font-semibold text-zinc-900 dark:text-white">
                                                    {{ $service->name }}
                                                    <span class="font-normal text-zinc-500">– {{ $variant->name }}</span>
                                                </div>
                                                <div class="mt-1 text-xs text-zinc-500">
                                                    {{ money($variant->unit_price) }} / {{ $service->unit }}
                                                    @if(bccomp($variant->min_quantity, '1', 3) > 0)
                                                        · {{ __('min') }} {{ qty($variant->min_quantity) }}
                                                    @endif
                                                </div>
                                            </button>
                                        @endforeach
                                    @endif
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @if($products->isNotEmpty())
                        <div>
                            <div class="mb-2 text-[10px] font-semibold uppercase tracking-[0.16em] text-zinc-400">{{ __('Products') }}</div>
                            <div class="grid gap-2 sm:grid-cols-2">
                                @foreach($products as $product)
                                    <button type="button"
                                            wire:click="addProduct({{ $product->id }})"
                                            class="rounded-xl border border-zinc-200 bg-white px-3.5 py-3 text-start transition hover:border-[#D4A017] hover:bg-amber-50/60 dark:border-zinc-700 dark:bg-zinc-900 dark:hover:border-[#D4A017] dark:hover:bg-zinc-800">
                                        <div class="font-semibold text-zinc-900 dark:text-white">{{ $product->name }}</div>
                                        <div class="mt-1 text-xs text-zinc-500">
                                            {{ $product->selling_price !== null ? money($product->selling_price) : __('Price at billing') }}
                                            · {{ __('stock') }} {{ qty($product->current_stock) }} {{ $product->unit }}
                                        </div>
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @if($services->isEmpty() && $products->isEmpty())
                        <x-empty-state
                            icon="magnifying-glass"
                            :title="__('Nothing matches')"
                            :description="__('Try another search or add a custom line.')"
                        />
                    @endif

                    <flux:button wire:click="addCustomLine" icon="plus" size="sm" variant="ghost" class="w-full justify-start">
                        {{ __('Custom line') }}
                    </flux:button>
                </div>
            </div>
        </section>

        {{-- Current bill --}}
        <section class="xl:col-span-3">
            <div class="overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-800">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-100 px-4 py-4 dark:border-zinc-700">
                    <div>
                        <flux:heading size="lg">{{ __('Current bill') }}</flux:heading>
                        <div class="mt-0.5 text-xs text-zinc-500">
                            {{ $customerId ? __('Customer selected') : __('Walk-in customer') }}
                            @if($paymentMode === 'credit')
                                · <span class="font-medium text-amber-600">{{ __('Credit / due') }}</span>
                            @endif
                        </div>
                    </div>
                    <flux:badge size="sm" :color="$lines ? 'green' : 'zinc'">
                        {{ trans_choice(':count item|:count items', count($lines), ['count' => count($lines)]) }}
                    </flux:badge>
                </div>

                @error('lines')
                    <flux:callout variant="danger" icon="exclamation-triangle" class="m-4 mb-0">
                        <flux:callout.text>{{ $message }}</flux:callout.text>
                    </flux:callout>
                @enderror

                <div class="divide-y divide-zinc-100 px-4 dark:divide-zinc-700">
                    @forelse($lines as $i => $line)
                        <div wire:key="line-{{ $i }}" class="grid gap-3 py-4 sm:grid-cols-[minmax(0,1fr)_128px_116px_34px] sm:items-center">
                            <div class="min-w-0">
                                @if($line['service_id'] === null && $line['product_id'] === null)
                                    <flux:input
                                        wire:model="lines.{{ $i }}.description"
                                        size="sm"
                                        :placeholder="__('Custom item description')"
                                        autofocus
                                    />
                                    @error("lines.$i.description")
                                        <div class="mt-1 text-xs text-red-600">{{ $message }}</div>
                                    @enderror
                                @else
                                    <div class="truncate font-semibold text-zinc-900 dark:text-white">{{ $line['description'] }}</div>
                                    <div class="mt-1 text-xs text-zinc-500">
                                        {{ $line['type'] === 'product' ? __('Stock item') : __('Service') }}
                                        · {{ $line['unit'] }}
                                    </div>
                                @endif
                            </div>

                            <div>
                                <div class="mb-1 text-[10px] font-medium uppercase tracking-wide text-zinc-400 sm:hidden">{{ __('Qty') }}</div>
                                <div class="grid h-9 grid-cols-[34px_1fr_34px] overflow-hidden rounded-lg border border-zinc-200 dark:border-zinc-600">
                                    <button type="button"
                                            wire:click="decreaseQuantity({{ $i }})"
                                            class="bg-zinc-50 text-lg text-zinc-600 hover:bg-zinc-100 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-700">−</button>
                                    <input type="number"
                                           step="any"
                                           min="0.001"
                                           wire:model.live.debounce.300ms="lines.{{ $i }}.quantity"
                                           class="min-w-0 border-x border-zinc-200 bg-white px-1 text-center text-sm font-semibold outline-none dark:border-zinc-600 dark:bg-zinc-800" />
                                    <button type="button"
                                            wire:click="increaseQuantity({{ $i }})"
                                            class="bg-zinc-50 text-lg text-zinc-600 hover:bg-zinc-100 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-700">+</button>
                                </div>
                            </div>

                            <div>
                                <div class="mb-1 text-[10px] font-medium uppercase tracking-wide text-zinc-400 sm:hidden">{{ __('Price') }}</div>
                                <flux:input
                                    wire:model.live.debounce.300ms="lines.{{ $i }}.unit_price"
                                    size="sm"
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    icon="currency-rupee"
                                    class="text-end"
                                    :autofocus="$line['unit_price'] === ''"
                                />
                                @error("lines.$i.unit_price")
                                    <div class="mt-1 text-xs text-red-600">{{ __('Required') }}</div>
                                @enderror
                            </div>

                            <div class="flex items-center justify-between gap-3 sm:block sm:text-end">
                                <div class="sm:hidden">
                                    <div class="text-[10px] font-medium uppercase tracking-wide text-zinc-400">{{ __('Amount') }}</div>
                                    <div class="mt-1 font-semibold tabular-nums">
                                        {{ money(\\App\\Support\\Money::sub(\\App\\Support\\Money::mul((float)($line['quantity'] ?: 0), (float)($line['unit_price'] ?: 0)), (float)($line['discount_amount'] ?: 0))) }}
                                    </div>
                                </div>
                                <flux:button wire:click="removeLine({{ $i }})" size="xs" variant="ghost" icon="x-mark" />
                            </div>

                            <div class="hidden sm:col-start-3 sm:row-start-2 sm:block sm:text-end">
                                <span class="text-xs text-zinc-400">{{ __('Line total') }}</span>
                                <span class="ml-2 font-semibold tabular-nums">
                                    {{ money(\\App\\Support\\Money::sub(\\App\\Support\\Money::mul((float)($line['quantity'] ?: 0), (float)($line['unit_price'] ?: 0)), (float)($line['discount_amount'] ?: 0))) }}
                                </span>
                            </div>
                        </div>
                    @empty
                        <div class="py-12 text-center">
                            <flux:icon name="shopping-cart" class="mx-auto mb-3 size-8 text-zinc-300" />
                            <div class="font-medium text-zinc-600 dark:text-zinc-300">{{ __('Tap a service on the left to start the bill.') }}</div>
                            <div class="mt-1 text-xs text-zinc-400">{{ __('For most counter bills you only need service, quantity and payment mode.') }}</div>
                        </div>
                    @endforelse
                </div>

                {{-- Total --}}
                <div class="border-t border-zinc-200 bg-zinc-50 px-4 py-4 dark:border-zinc-700 dark:bg-zinc-900/70">
                    @if(bccomp($totals['discount'], '0', 2) > 0 || $totals['tax_rate'] !== null)
                        <div class="mb-2 space-y-1 text-sm">
                            <div class="flex justify-between text-zinc-500">
                                <span>{{ __('Subtotal') }}</span><span class="tabular-nums">{{ money($totals['subtotal']) }}</span>
                            </div>
                            @if(bccomp($totals['discount'], '0', 2) > 0)
                                <div class="flex justify-between text-zinc-500">
                                    <span>{{ __('Discount') }}</span><span class="tabular-nums">−{{ money($totals['discount']) }}</span>
                                </div>
                            @endif
                            @if($totals['tax_rate'] !== null)
                                <div class="flex justify-between text-zinc-500">
                                    <span>{{ setting('tax.label') }} {{ $totals['tax_rate'] }}%</span><span class="tabular-nums">{{ money($totals['tax']) }}</span>
                                </div>
                            @endif
                        </div>
                    @endif

                    <div class="flex items-end justify-between gap-4">
                        <div class="text-sm text-zinc-500">{{ __('Total') }}</div>
                        <div class="text-3xl font-bold tracking-tight tabular-nums text-zinc-950 dark:text-white">{{ money($totals['total']) }}</div>
                    </div>
                </div>

                {{-- Fast payment --}}
                <div class="border-t border-zinc-200 px-4 py-4 dark:border-zinc-700">
                    <div class="mb-2 text-[10px] font-semibold uppercase tracking-[0.16em] text-zinc-400">{{ __('Payment') }}</div>
                    <div class="grid gap-2 sm:grid-cols-3">
                        <button type="button"
                                wire:click="choosePaymentMode('cash')"
                                class="rounded-xl border px-3 py-3 text-start transition {{ $paymentMode === 'cash' ? 'border-zinc-900 bg-zinc-900 text-white dark:border-white dark:bg-white dark:text-zinc-900' : 'border-zinc-200 hover:border-zinc-400 dark:border-zinc-700' }}">
                            <div class="font-semibold">{{ __('Cash') }}</div>
                            <div class="mt-0.5 text-xs opacity-60">{{ __('Full payment') }}</div>
                        </button>

                        <button type="button"
                                wire:click="choosePaymentMode('upi')"
                                class="rounded-xl border px-3 py-3 text-start transition {{ $paymentMode === 'upi' ? 'border-zinc-900 bg-zinc-900 text-white dark:border-white dark:bg-white dark:text-zinc-900' : 'border-zinc-200 hover:border-zinc-400 dark:border-zinc-700' }}">
                            <div class="font-semibold">{{ __('UPI') }}</div>
                            <div class="mt-0.5 text-xs opacity-60">{{ __('Full payment') }}</div>
                        </button>

                        <button type="button"
                                wire:click="choosePaymentMode('credit')"
                                @click="more = true"
                                class="rounded-xl border px-3 py-3 text-start transition {{ $paymentMode === 'credit' ? 'border-amber-500 bg-amber-50 text-amber-950 dark:border-amber-500 dark:bg-amber-950/30 dark:text-amber-200' : 'border-zinc-200 hover:border-amber-400 dark:border-zinc-700' }}">
                            <div class="font-semibold">{{ __('Due / Credit') }}</div>
                            <div class="mt-0.5 text-xs opacity-60">{{ __('Customer required') }}</div>
                        </button>
                    </div>

                    <div class="mt-3 flex items-center justify-between text-sm">
                        <span class="text-zinc-500">
                            @if($paymentMode === 'cash')
                                {{ __('Cash received in full') }}
                            @elseif($paymentMode === 'upi')
                                {{ __('UPI received in full') }}
                            @elseif($paymentMode === 'credit')
                                {{ __('No payment received now') }}
                            @else
                                {{ __('Custom / partial payment') }}
                            @endif
                        </span>

                        @if(bccomp($balance, '0', 2) > 0)
                            <span class="font-semibold tabular-nums text-amber-600">{{ __('Due') }} {{ money($balance) }}</span>
                        @else
                            <span class="font-semibold text-emerald-600">{{ __('Paid') }}</span>
                        @endif
                    </div>
                </div>

                {{-- Advanced options --}}
                <div class="border-t border-zinc-200 px-4 dark:border-zinc-700">
                    <button type="button"
                            @click="more = !more"
                            class="flex w-full items-center justify-between py-3 text-start text-sm font-semibold text-zinc-600 dark:text-zinc-300">
                        <span>{{ __('More options') }} <span class="font-normal text-zinc-400">— {{ __('customer, discount, tax, notes, partial payment') }}</span></span>
                        <span x-text="more ? '−' : '+'" class="text-lg"></span>
                    </button>

                    <div x-show="more" x-cloak class="space-y-4 pb-4">
                        <div>
                            <flux:label>{{ $paymentMode === 'credit' ? __('Customer (required for credit)') : __('Customer (optional for walk-in)') }}</flux:label>
                            <div class="mt-1">
                                <livewire:customers.picker wire:model="customerId" :required="$paymentMode === 'credit'" />
                            </div>
                            @error('customerId')
                                <div class="mt-1 text-xs text-red-600">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <flux:input wire:model.live.debounce.300ms="discount" type="number" step="0.01" min="0" :label="__('Bill discount (₹)')" size="sm" />

                            @if($taxEnabled)
                                <div class="flex items-end pb-1">
                                    <flux:switch wire:model.live="applyTax" :label="__('Apply :label @ :rate%', ['label' => setting('tax.label'), 'rate' => setting('tax.rate')])" />
                                </div>
                            @endif
                        </div>

                        <flux:textarea wire:model="notes" :label="__('Notes (printed on bill)')" rows="2" size="sm" />

                        <div class="rounded-xl border border-dashed border-zinc-300 p-3 dark:border-zinc-600">
                            @if($paymentMode !== 'manual')
                                <div class="flex flex-wrap items-center justify-between gap-3">
                                    <div>
                                        <div class="text-sm font-semibold">{{ __('Partial / other payment') }}</div>
                                        <div class="text-xs text-zinc-500">{{ __('Use this only when the customer pays part now or uses another payment method.') }}</div>
                                    </div>
                                    <flux:button wire:click="choosePaymentMode('manual')" size="sm" variant="ghost">{{ __('Use custom payment') }}</flux:button>
                                </div>
                            @else
                                <div class="grid gap-3 sm:grid-cols-3">
                                    <div class="flex items-end gap-2">
                                        <flux:input wire:model.live.debounce.300ms="paymentAmount" type="number" step="0.01" min="0" :label="__('Received now (₹)')" size="sm" />
                                        <flux:button wire:click="payFull" size="sm" variant="ghost">{{ __('Full') }}</flux:button>
                                    </div>

                                    <flux:select wire:model="paymentMethodId" :label="__('Method')" size="sm">
                                        @foreach($methods as $method)
                                            <flux:select.option :value="$method->id">{{ $method->name }}</flux:select.option>
                                        @endforeach
                                    </flux:select>

                                    <flux:input wire:model="paymentReference" :label="__('Reference (optional)')" size="sm" />
                                </div>

                                @error('paymentAmount')<div class="mt-1 text-xs text-red-600">{{ $message }}</div>@enderror
                                @error('paymentMethodId')<div class="mt-1 text-xs text-red-600">{{ $message }}</div>@enderror
                            @endif
                        </div>
                    </div>
                </div>

                {{-- Save --}}
                <div class="grid gap-2 border-t border-zinc-200 p-4 dark:border-zinc-700 sm:grid-cols-[1fr_1.35fr]">
                    <flux:button wire:click="saveOnly" variant="ghost" wire:loading.attr="disabled">
                        {{ __('Save only') }}
                    </flux:button>
                    <flux:button wire:click="save" variant="primary" icon="printer" wire:loading.attr="disabled">
                        {{ __('Save & print') }}
                    </flux:button>
                </div>
            </div>
        </section>
    </div>
</div>

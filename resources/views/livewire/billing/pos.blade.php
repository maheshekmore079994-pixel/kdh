<div
    x-data="{
        more: false,
        tendered: '',
        total: {{ (float) $totals['total'] }},
        get change() { const t = parseFloat(this.tendered); return isNaN(t) ? null : Math.round((t - this.total) * 100) / 100; },
        focusSearch() { this.$refs.search?.querySelector('input')?.focus(); },
        keys(e) {
            if (e.key === 'F2') { e.preventDefault(); this.focusSearch(); }
            if (e.key === 'F8') { e.preventDefault(); $wire.save(); }
            if (e.key === 'F9') { e.preventDefault(); $wire.saveOnly(); }
        },
    }"
    x-effect="total = {{ (float) $totals['total'] }}"
    x-on:keydown.window="keys($event)"
    class="space-y-5"
>
    <x-page-header :title="__('New bill')" :subtitle="__('Tap a service, set the quantity, choose how they paid, print.')">
        <div class="hidden items-center gap-3 text-[11px] text-zinc-500 lg:flex">
            <span class="flex items-center gap-1"><x-kbd>F2</x-kbd> {{ __('search') }}</span>
            <span class="flex items-center gap-1"><x-kbd>F8</x-kbd> {{ __('save & print') }}</span>
            <span class="flex items-center gap-1"><x-kbd>F9</x-kbd> {{ __('save only') }}</span>
        </div>
        <flux:button :href="route('invoices.index')" size="sm" variant="ghost" icon="document-text" wire:navigate>{{ __('Invoices') }}</flux:button>
    </x-page-header>

    <div class="grid gap-5 xl:grid-cols-5">
        {{-- Fast catalogue --}}
        <section class="xl:col-span-2">
            <div class="kdh-card p-4 xl:sticky xl:top-4">
                <div x-ref="search">
                    <flux:input
                        wire:model.live.debounce.200ms="search"
                        icon="magnifying-glass"
                        :placeholder="__('Search service or product… (F2)')"
                        autofocus
                        autocomplete="off"
                        clearable
                    />
                </div>

                @if($categories->isNotEmpty() && !$search)
                    <div class="mt-3 flex flex-wrap gap-1.5">
                        <button type="button" wire:click="selectCategory(null)"
                                class="rounded-full border px-3 py-1.5 text-xs font-semibold transition {{ $serviceCategoryId === null ? 'border-ink bg-ink text-white dark:border-gold-300 dark:bg-gold-300 dark:text-ink' : 'border-zinc-200 bg-white text-zinc-600 hover:border-gold-400 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300' }}">
                            {{ __('Popular') }}
                        </button>
                        @foreach($categories as $category)
                            <button type="button" wire:click="selectCategory({{ $category->id }})"
                                    class="rounded-full border px-3 py-1.5 text-xs font-semibold transition {{ $serviceCategoryId === $category->id ? 'border-ink bg-ink text-white dark:border-gold-300 dark:bg-gold-300 dark:text-ink' : 'border-zinc-200 bg-white text-zinc-600 hover:border-gold-400 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300' }}">
                                {{ $category->name }}
                            </button>
                        @endforeach
                    </div>
                @endif

                <div class="mt-4 max-h-[66vh] space-y-4 overflow-y-auto pr-1" wire:loading.class="opacity-60" wire:target="search,selectCategory">
                    @if($services->isNotEmpty())
                        <div>
                            <div class="kdh-eyebrow mb-2">{{ $search ? __('Matching services') : __('Quick services') }}</div>
                            <div class="grid gap-2 sm:grid-cols-2">
                                @foreach($services as $service)
                                    @if($service->variants->isEmpty())
                                        <button type="button" wire:click="addService({{ $service->id }})"
                                                class="group rounded-xl border px-3.5 py-3 text-start transition hover:-translate-y-0.5 hover:border-gold-400 hover:shadow-card {{ $service->default_price === null ? 'border-dashed border-amber-300 bg-amber-50/60 dark:border-amber-800 dark:bg-amber-950/15' : 'border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900' }}">
                                            <div class="font-semibold leading-snug text-zinc-900 dark:text-white">{{ $service->name }}</div>
                                            @if($service->default_price !== null)
                                                <div class="kdh-money mt-1 text-xs text-zinc-500">{{ money($service->default_price) }} / {{ $service->unit }}</div>
                                            @else
                                                <div class="mt-1 text-xs font-medium text-amber-700 dark:text-amber-400">{{ __('Price at counter') }}</div>
                                            @endif
                                        </button>
                                    @else
                                        @foreach($service->variants as $variant)
                                            <button type="button" wire:click="addService({{ $service->id }}, {{ $variant->id }})"
                                                    class="group rounded-xl border border-zinc-200 bg-white px-3.5 py-3 text-start transition hover:-translate-y-0.5 hover:border-gold-400 hover:shadow-card dark:border-zinc-700 dark:bg-zinc-900">
                                                <div class="font-semibold leading-snug text-zinc-900 dark:text-white">
                                                    {{ $service->name }} <span class="font-normal text-zinc-500">– {{ $variant->name }}</span>
                                                </div>
                                                <div class="kdh-money mt-1 text-xs text-zinc-500">
                                                    {{ money($variant->unit_price) }} / {{ $service->unit }}
                                                    @if(bccomp($variant->min_quantity, '1', 3) > 0) · {{ __('min') }} {{ qty($variant->min_quantity) }} @endif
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
                            <div class="kdh-eyebrow mb-2">{{ __('Products') }}</div>
                            <div class="grid gap-2 sm:grid-cols-2">
                                @foreach($products as $product)
                                    <button type="button" wire:click="addProduct({{ $product->id }})"
                                            class="rounded-xl border border-zinc-200 bg-white px-3.5 py-3 text-start transition hover:-translate-y-0.5 hover:border-gold-400 hover:shadow-card dark:border-zinc-700 dark:bg-zinc-900">
                                        <div class="font-semibold leading-snug text-zinc-900 dark:text-white">{{ $product->name }}</div>
                                        <div class="kdh-money mt-1 text-xs text-zinc-500">
                                            {{ $product->selling_price !== null ? money($product->selling_price) : __('Price at counter') }}
                                            · <span class="{{ bccomp($product->current_stock, '0', 3) <= 0 ? 'text-red-600' : '' }}">{{ __('stock') }} {{ qty($product->current_stock) }} {{ $product->unit }}</span>
                                        </div>
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @if($services->isEmpty() && $products->isEmpty())
                        <x-empty-state icon="magnifying-glass" :title="__('Nothing matches')" :description="__('Try another word, or add a custom line and type the price.')" compact />
                    @endif

                    <flux:button wire:click="addCustomLine" icon="plus" size="sm" variant="ghost" class="w-full justify-start">{{ __('Custom line (anything not in the list)') }}</flux:button>
                </div>
            </div>
        </section>

        {{-- Current bill --}}
        <section class="xl:col-span-3">
            <div class="kdh-card overflow-hidden">
                {{-- Who is at the counter --}}
                <div class="border-b border-zinc-100 px-4 py-3 dark:border-zinc-700">
                    @if($who)
                        <div class="flex flex-wrap items-center gap-3">
                            <span class="grid size-10 shrink-0 place-items-center rounded-full bg-gold-100 font-display text-sm font-extrabold text-gold-800 dark:bg-gold-900/40 dark:text-gold-200">{{ mb_strtoupper(mb_substr($who['customer']->name, 0, 1)) }}</span>
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                    <a href="{{ route('customers.show', $who['customer']) }}" wire:navigate class="truncate font-display text-base font-bold text-zinc-900 hover:underline dark:text-white">{{ $who['customer']->name }}</a>
                                    <span class="kdh-money text-sm text-zinc-500">{{ $who['customer']->mobile }}</span>
                                    @if(bccomp($who['due'], '0', 2) > 0)
                                        <flux:badge size="sm" color="amber">{{ __('Earlier dues :amount', ['amount' => money($who['due'])]) }}</flux:badge>
                                    @else
                                        <flux:badge size="sm" color="green">{{ __('No dues') }}</flux:badge>
                                    @endif
                                </div>
                                <div class="mt-0.5 flex flex-wrap items-center gap-x-3 text-xs text-zinc-500">
                                    @if($who['last_visit'])<span>{{ __('Last bill :date', ['date' => $who['last_visit']->format('d M Y')]) }}</span>@else<span>{{ __('First bill') }}</span>@endif
                                    @foreach($who['jobs'] as $job)
                                        <a href="{{ route('jobs.show', $job) }}" wire:navigate class="inline-flex items-center gap-1 hover:underline">
                                            <flux:icon.briefcase class="size-3" /> {{ $job->job_number }} · {{ $job->status->label() }}
                                        </a>
                                    @endforeach
                                </div>
                            </div>
                            <flux:button wire:click="$set('customerId', null)" size="xs" variant="ghost" icon="x-mark">{{ __('Change') }}</flux:button>
                        </div>
                    @else
                        <div class="flex flex-wrap items-center gap-3">
                            <span class="grid size-10 shrink-0 place-items-center rounded-full bg-zinc-100 text-zinc-500 dark:bg-zinc-700"><flux:icon.user class="size-5" /></span>
                            <div class="min-w-0 flex-1">
                                <div class="text-xs font-semibold text-zinc-500">{{ $paymentMode === 'credit' ? __('Customer (required for due bills)') : __('Walk-in · add a customer to track dues & history') }}</div>
                                <div class="mt-1 max-w-md">
                                    <livewire:customers.picker wire:model="customerId" :required="$paymentMode === 'credit'" />
                                </div>
                                @error('customerId')<div class="mt-1 text-xs text-red-600">{{ $message }}</div>@enderror
                            </div>
                        </div>
                    @endif
                </div>

                @error('lines')
                    <flux:callout variant="danger" icon="exclamation-triangle" class="m-4 mb-0">
                        <flux:callout.text>{{ $message }}</flux:callout.text>
                    </flux:callout>
                @enderror

                {{-- Lines --}}
                <div class="divide-y divide-zinc-100 px-4 dark:divide-zinc-700">
                    @forelse($lines as $i => $line)
                        <div wire:key="line-{{ $i }}" class="grid gap-3 py-3.5 sm:grid-cols-[minmax(0,1fr)_124px_112px_96px_34px] sm:items-center">
                            <div class="min-w-0">
                                @if($line['service_id'] === null && $line['product_id'] === null)
                                    <flux:input wire:model="lines.{{ $i }}.description" size="sm" :placeholder="__('What was done?')" autofocus />
                                    @error("lines.$i.description")<div class="mt-1 text-xs text-red-600">{{ $message }}</div>@enderror
                                @else
                                    <div class="truncate font-semibold text-zinc-900 dark:text-white">{{ $line['description'] }}</div>
                                    <div class="mt-0.5 text-xs text-zinc-500">{{ $line['type'] === 'product' ? __('Stock item') : __('Service') }} · {{ $line['unit'] }}</div>
                                @endif
                            </div>

                            <div>
                                <div class="mb-1 text-[10px] font-medium uppercase tracking-wide text-zinc-400 sm:hidden">{{ __('Qty') }}</div>
                                <div class="grid h-9 grid-cols-[32px_1fr_32px] overflow-hidden rounded-lg border border-zinc-200 dark:border-zinc-600">
                                    <button type="button" wire:click="decreaseQuantity({{ $i }})" class="bg-zinc-50 text-lg text-zinc-600 hover:bg-zinc-100 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-700" aria-label="{{ __('Less') }}">−</button>
                                    <input type="number" step="any" min="0.001" wire:model.live.debounce.300ms="lines.{{ $i }}.quantity"
                                           class="kdh-money min-w-0 border-x border-zinc-200 bg-white px-1 text-center text-sm font-semibold outline-none dark:border-zinc-600 dark:bg-zinc-800" />
                                    <button type="button" wire:click="increaseQuantity({{ $i }})" class="bg-zinc-50 text-lg text-zinc-600 hover:bg-zinc-100 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-700" aria-label="{{ __('More') }}">+</button>
                                </div>
                            </div>

                            <div>
                                <div class="mb-1 text-[10px] font-medium uppercase tracking-wide text-zinc-400 sm:hidden">{{ __('Price') }}</div>
                                <flux:input wire:model.live.debounce.300ms="lines.{{ $i }}.unit_price" size="sm" type="number" step="0.01" min="0" icon="currency-rupee" class="text-end" :autofocus="$line['unit_price'] === ''" />
                                @error("lines.$i.unit_price")<div class="mt-1 text-xs text-red-600">{{ __('Required') }}</div>@enderror
                            </div>

                            <div class="flex items-center justify-between sm:block sm:text-end">
                                <span class="text-[10px] font-medium uppercase tracking-wide text-zinc-400 sm:hidden">{{ __('Amount') }}</span>
                                <span class="kdh-money font-semibold">{{ money($this->lineTotal($i)) }}</span>
                            </div>

                            <div class="hidden sm:block sm:text-end">
                                <flux:button wire:click="removeLine({{ $i }})" size="xs" variant="ghost" icon="x-mark" :aria-label="__('Remove')" />
                            </div>
                        </div>
                    @empty
                        <div class="py-10 text-center">
                            <flux:icon name="shopping-cart" class="mx-auto mb-3 size-8 text-zinc-300" />
                            <div class="font-medium text-zinc-600 dark:text-zinc-300">{{ __('Tap a service on the left to start the bill.') }}</div>
                            <div class="mt-1 text-xs text-zinc-400">{{ __('Most counter bills need just service, quantity and how they paid.') }}</div>
                        </div>
                    @endforelse
                </div>

                {{-- Total --}}
                <div class="border-t border-zinc-200 bg-zinc-50 px-4 py-4 dark:border-zinc-700 dark:bg-zinc-900/70">
                    @if(bccomp($totals['discount'], '0', 2) > 0 || $totals['tax_rate'] !== null)
                        <div class="mb-2 space-y-1 text-sm">
                            <div class="flex justify-between text-zinc-500"><span>{{ __('Subtotal') }}</span><span class="kdh-money">{{ money($totals['subtotal']) }}</span></div>
                            @if(bccomp($totals['discount'], '0', 2) > 0)
                                <div class="flex justify-between text-zinc-500"><span>{{ __('Discount') }}</span><span class="kdh-money">−{{ money($totals['discount']) }}</span></div>
                            @endif
                            @if($totals['tax_rate'] !== null)
                                <div class="flex justify-between text-zinc-500"><span>{{ setting('tax.label') }} {{ $totals['tax_rate'] }}%</span><span class="kdh-money">{{ money($totals['tax']) }}</span></div>
                            @endif
                        </div>
                    @endif
                    <div class="flex items-end justify-between gap-4">
                        <div class="text-sm text-zinc-500">{{ __('Total') }}</div>
                        <div class="kdh-display kdh-money text-[40px] leading-none">{{ money($totals['total']) }}</div>
                    </div>
                </div>

                {{-- Payment --}}
                <div class="border-t border-zinc-200 px-4 py-4 dark:border-zinc-700">
                    <div class="kdh-eyebrow mb-2">{{ __('How did they pay?') }}</div>
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                        @foreach([
                            'cash' => [__('Cash'), __('Paid in full'), 'banknotes'],
                            'upi' => [__('UPI'), __('Paid in full'), 'device-phone-mobile'],
                            'credit' => [__('Due'), __('Pay later'), 'clock'],
                            'manual' => [__('Split / other'), __('Part now, rest later'), 'adjustments-horizontal'],
                        ] as $mode => [$label, $hint, $icon])
                            <button type="button" wire:click="choosePaymentMode('{{ $mode }}')" @if($mode === 'manual') @click="more = true" @endif
                                    class="flex items-center gap-2.5 rounded-xl border px-3 py-2.5 text-start transition {{ $paymentMode === $mode ? ($mode === 'credit' ? 'border-amber-500 bg-amber-50 text-amber-950 dark:bg-amber-950/30 dark:text-amber-100' : 'border-ink bg-ink text-white dark:border-gold-300 dark:bg-gold-300 dark:text-ink') : 'border-zinc-200 hover:border-zinc-400 dark:border-zinc-700' }}">
                                <flux:icon :name="$icon" class="size-5 shrink-0 opacity-80" />
                                <span class="min-w-0">
                                    <span class="block text-sm font-semibold leading-tight">{{ $label }}</span>
                                    <span class="block truncate text-[11px] opacity-60">{{ $hint }}</span>
                                </span>
                            </button>
                        @endforeach
                    </div>

                    <div class="mt-3 flex flex-wrap items-center justify-between gap-3 text-sm">
                        @if($paymentMode === 'cash')
                            <div class="flex items-center gap-2">
                                <label class="text-zinc-500" for="tendered">{{ __('Cash given') }}</label>
                                <input id="tendered" type="number" inputmode="decimal" step="1" min="0" x-model="tendered" placeholder="₹" class="kdh-money h-8 w-28 rounded-lg border border-zinc-200 bg-white px-2 text-end text-sm outline-none focus:border-gold-400 dark:border-zinc-600 dark:bg-zinc-900" />
                                <template x-if="change !== null && change >= 0"><span class="kdh-money font-semibold text-leaf">{{ __('Return') }} ₹<span x-text="change.toFixed(2)"></span></span></template>
                                <template x-if="change !== null && change < 0"><span class="kdh-money font-semibold text-red-600">{{ __('Short by') }} ₹<span x-text="Math.abs(change).toFixed(2)"></span></span></template>
                            </div>
                        @elseif($paymentMode === 'upi')
                            <span class="text-zinc-500">{{ __('Confirm the UPI success screen before saving.') }}</span>
                        @elseif($paymentMode === 'credit')
                            <span class="text-zinc-500">{{ __('No money received now. The bill stays open under the customer.') }}</span>
                        @else
                            <span class="text-zinc-500">{{ __('Enter the amount received below.') }}</span>
                        @endif

                        @if(bccomp($balance, '0', 2) > 0)
                            <span class="kdh-money font-semibold text-amber-600">{{ __('Due') }} {{ money($balance) }}</span>
                        @else
                            <span class="font-semibold text-leaf">{{ __('Paid') }}</span>
                        @endif
                    </div>
                </div>

                {{-- More options --}}
                <div class="border-t border-zinc-200 px-4 dark:border-zinc-700">
                    <button type="button" @click="more = !more" class="flex w-full items-center justify-between py-3 text-start text-sm font-semibold text-zinc-600 dark:text-zinc-300">
                        <span>{{ __('More options') }} <span class="font-normal text-zinc-400">— {{ __('discount, tax, notes, split payment') }}</span></span>
                        <flux:icon.chevron-down class="size-4 transition" x-bind:class="more && 'rotate-180'" />
                    </button>

                    <div x-show="more" x-cloak class="space-y-4 pb-4">
                        <div class="grid gap-3 sm:grid-cols-2">
                            <flux:input wire:model.live.debounce.300ms="discount" type="number" step="0.01" min="0" :label="__('Bill discount (₹)')" size="sm" />
                            @if($taxEnabled)
                                <div class="flex items-end pb-1">
                                    <flux:switch wire:model.live="applyTax" :label="__('Apply :label @ :rate%', ['label' => setting('tax.label'), 'rate' => setting('tax.rate')])" />
                                </div>
                            @endif
                        </div>

                        <flux:textarea wire:model="notes" :label="__('Notes (printed on bill)')" rows="2" size="sm" />

                        @if($paymentMode === 'manual')
                            <div class="rounded-xl border border-dashed border-zinc-300 p-3 dark:border-zinc-600">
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
                            </div>
                        @endif
                    </div>
                </div>

                {{-- Save --}}
                <div class="grid gap-2 border-t border-zinc-200 p-4 dark:border-zinc-700 sm:grid-cols-[1fr_1.4fr]">
                    <flux:button wire:click="saveOnly" variant="ghost" wire:loading.attr="disabled">{{ __('Save only') }} <x-kbd class="ms-1 hidden sm:inline-flex">F9</x-kbd></flux:button>
                    <flux:button wire:click="save" variant="primary" icon="printer" wire:loading.attr="disabled">{{ __('Save & print') }} <x-kbd class="ms-1 hidden sm:inline-flex">F8</x-kbd></flux:button>
                </div>
            </div>
        </section>
    </div>
</div>

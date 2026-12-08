<div class="space-y-5">
    <x-page-header :title="__('Services & prices')" :subtitle="__('Daily price management for billing. Manual-price services stay available until you set a fixed rate.')">
        <flux:input
            wire:model.live.debounce.250ms="search"
            icon="magnifying-glass"
            :placeholder="__('Search services')"
            size="sm"
            class="w-64"
        />
        <flux:button wire:click="createCategory" icon="plus" size="sm">{{ __('Category') }}</flux:button>
        <flux:button wire:click="createService" icon="plus" size="sm" variant="primary">{{ __('Service') }}</flux:button>
    </x-page-header>

    <div class="grid gap-5 xl:grid-cols-[260px_minmax(0,1fr)]">
        {{-- Category rail --}}
        <aside class="self-start rounded-2xl border border-zinc-200 bg-white p-2 shadow-sm dark:border-zinc-700 dark:bg-zinc-800 xl:sticky xl:top-4">
            <div class="px-2 pb-2 pt-1 text-[10px] font-semibold uppercase tracking-[0.16em] text-zinc-400">
                {{ __('Categories') }}
            </div>

            <div class="space-y-1">
                @foreach($categories as $cat)
                    <button
                        type="button"
                        wire:click="selectCategory({{ $cat->id }})"
                        class="flex w-full items-center gap-2 rounded-xl px-3 py-2.5 text-start transition {{ !$search && $categoryId === $cat->id ? 'bg-zinc-900 text-white dark:bg-white dark:text-zinc-900' : 'text-zinc-700 hover:bg-zinc-100 dark:text-zinc-200 dark:hover:bg-zinc-700' }}"
                    >
                        <span class="min-w-0 flex-1 truncate {{ $cat->is_active ? '' : 'line-through opacity-60' }}">{{ $cat->name }}</span>
                        <span class="rounded-full px-2 py-0.5 text-xs tabular-nums {{ !$search && $categoryId === $cat->id ? 'bg-white/15 dark:bg-zinc-900/10' : 'bg-zinc-100 text-zinc-500 dark:bg-zinc-900 dark:text-zinc-400' }}">
                            {{ $cat->services_count }}
                        </span>
                    </button>
                @endforeach
            </div>

            @if($currentCategory)
                <div class="mt-2 border-t border-zinc-100 px-2 pt-2 dark:border-zinc-700">
                    <div class="mb-2 flex flex-wrap gap-1">
                        @unless($currentCategory->is_active)
                            <flux:badge size="sm" color="zinc">{{ __('Inactive') }}</flux:badge>
                        @endunless
                        @unless($currentCategory->show_on_website)
                            <flux:badge size="sm" color="zinc">{{ __('Website hidden') }}</flux:badge>
                        @endunless
                    </div>
                    <flux:button wire:click="editCategory({{ $currentCategory->id }})" size="xs" variant="ghost" icon="pencil-square">
                        {{ __('Edit category') }}
                    </flux:button>
                </div>
            @endif
        </aside>

        <section class="min-w-0 space-y-4">
            {{-- Category summary --}}
            <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-5">
                <button type="button"
                        wire:click="$set('priceFilter', 'all')"
                        class="rounded-xl border p-3 text-start transition {{ $priceFilter === 'all' ? 'border-zinc-900 bg-zinc-900 text-white dark:border-white dark:bg-white dark:text-zinc-900' : 'border-zinc-200 bg-white hover:border-zinc-400 dark:border-zinc-700 dark:bg-zinc-800' }}">
                    <div class="text-[10px] font-semibold uppercase tracking-[0.12em] opacity-60">{{ __('All') }}</div>
                    <div class="mt-1 text-xl font-bold tabular-nums">{{ $stats['total'] }}</div>
                </button>

                <button type="button"
                        wire:click="$set('priceFilter', 'priced')"
                        class="rounded-xl border p-3 text-start transition {{ $priceFilter === 'priced' ? 'border-emerald-600 bg-emerald-600 text-white' : 'border-zinc-200 bg-white hover:border-emerald-400 dark:border-zinc-700 dark:bg-zinc-800' }}">
                    <div class="text-[10px] font-semibold uppercase tracking-[0.12em] opacity-70">{{ __('Priced') }}</div>
                    <div class="mt-1 text-xl font-bold tabular-nums">{{ $stats['priced'] }}</div>
                </button>

                <button type="button"
                        wire:click="$set('priceFilter', 'manual')"
                        class="rounded-xl border p-3 text-start transition {{ $priceFilter === 'manual' ? 'border-amber-500 bg-amber-500 text-zinc-950' : 'border-zinc-200 bg-white hover:border-amber-400 dark:border-zinc-700 dark:bg-zinc-800' }}">
                    <div class="text-[10px] font-semibold uppercase tracking-[0.12em] opacity-70">{{ __('Manual price') }}</div>
                    <div class="mt-1 text-xl font-bold tabular-nums">{{ $stats['manual'] }}</div>
                </button>

                <button type="button"
                        wire:click="$set('priceFilter', 'variants')"
                        class="rounded-xl border p-3 text-start transition {{ $priceFilter === 'variants' ? 'border-sky-600 bg-sky-600 text-white' : 'border-zinc-200 bg-white hover:border-sky-400 dark:border-zinc-700 dark:bg-zinc-800' }}">
                    <div class="text-[10px] font-semibold uppercase tracking-[0.12em] opacity-70">{{ __('Variants') }}</div>
                    <div class="mt-1 text-xl font-bold tabular-nums">{{ $stats['variants'] }}</div>
                </button>

                <button type="button"
                        wire:click="$set('priceFilter', 'inactive')"
                        class="rounded-xl border p-3 text-start transition {{ $priceFilter === 'inactive' ? 'border-zinc-500 bg-zinc-500 text-white' : 'border-zinc-200 bg-white hover:border-zinc-400 dark:border-zinc-700 dark:bg-zinc-800' }}">
                    <div class="text-[10px] font-semibold uppercase tracking-[0.12em] opacity-70">{{ __('Inactive') }}</div>
                    <div class="mt-1 text-xl font-bold tabular-nums">{{ $stats['inactive'] }}</div>
                </button>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <flux:heading size="lg">
                        {{ $search ? __('Search results') : ($currentCategory?->name ?? __('Services')) }}
                    </flux:heading>
                    <div class="mt-1 text-sm text-zinc-500">
                        @if($priceFilter === 'manual')
                            {{ __('These services ask for a price during billing. Set a fixed rate when you know it.') }}
                        @elseif($priceFilter === 'variants')
                            {{ __('These services use multiple prices such as size, type or quantity.') }}
                        @else
                            {{ __('Click a price to change it. Status and website visibility can be changed without opening the full form.') }}
                        @endif
                    </div>
                </div>

                @if($priceFilter !== 'all')
                    <flux:button wire:click="$set('priceFilter', 'all')" size="sm" variant="ghost" icon="x-mark">{{ __('Clear filter') }}</flux:button>
                @endif
            </div>

            {{-- Compact service manager --}}
            <div class="overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-800">
                @forelse($services as $service)
                    <article class="border-b border-zinc-100 p-4 last:border-b-0 dark:border-zinc-700 {{ $service->is_active ? '' : 'bg-zinc-50/70 opacity-75 dark:bg-zinc-900/40' }}">
                        <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_180px_210px] lg:items-start">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-semibold text-zinc-950 dark:text-white {{ $service->is_active ? '' : 'line-through' }}">
                                        {{ $service->name }}
                                    </span>

                                    @if($service->code)
                                        <flux:badge size="sm" class="font-mono">{{ $service->code }}</flux:badge>
                                    @endif

                                    @if($service->variants->isNotEmpty())
                                        <flux:badge size="sm" color="sky">{{ trans_choice(':count price|:count prices', $service->variants->count(), ['count' => $service->variants->count()]) }}</flux:badge>
                                    @elseif($service->default_price === null)
                                        <flux:badge size="sm" color="amber">{{ __('Manual price') }}</flux:badge>
                                    @endif

                                    @unless($service->show_on_website)
                                        <flux:badge size="sm" color="zinc">{{ __('Website hidden') }}</flux:badge>
                                    @endunless
                                </div>

                                @if($service->description)
                                    <div class="mt-1 line-clamp-2 text-sm text-zinc-500">{{ $service->description }}</div>
                                @endif

                                <div class="mt-2 text-xs text-zinc-400">
                                    {{ __('Unit') }}: <span class="font-medium text-zinc-600 dark:text-zinc-300">{{ $service->unit }}</span>
                                </div>
                            </div>

                            <div>
                                <div class="mb-1 text-[10px] font-semibold uppercase tracking-[0.12em] text-zinc-400">{{ __('Base price') }}</div>

                                @if($service->variants->isNotEmpty() && $service->default_price === null)
                                    <button type="button"
                                            wire:click="editPrice({{ $service->id }})"
                                            class="w-full rounded-xl border border-dashed border-zinc-300 px-3 py-2.5 text-start text-sm text-zinc-500 hover:border-[#D4A017] hover:text-zinc-800 dark:border-zinc-600 dark:hover:text-white">
                                        {{ __('Variants only') }}
                                        <span class="block text-xs opacity-70">{{ __('Add base price if needed') }}</span>
                                    </button>
                                @elseif($service->default_price !== null)
                                    <button type="button"
                                            wire:click="editPrice({{ $service->id }})"
                                            class="w-full rounded-xl border border-zinc-200 bg-zinc-50 px-3 py-2.5 text-start transition hover:border-[#D4A017] hover:bg-amber-50 dark:border-zinc-700 dark:bg-zinc-900 dark:hover:border-[#D4A017] dark:hover:bg-zinc-800">
                                        <span class="text-lg font-bold tabular-nums">{{ money($service->default_price) }}</span>
                                        <span class="ml-1 text-xs text-zinc-500">/ {{ $service->unit }}</span>
                                        <span class="mt-0.5 block text-xs text-zinc-400">{{ __('Click to change') }}</span>
                                    </button>
                                @else
                                    <button type="button"
                                            wire:click="editPrice({{ $service->id }})"
                                            class="w-full rounded-xl border border-amber-300 bg-amber-50 px-3 py-2.5 text-start text-amber-900 transition hover:border-amber-500 dark:border-amber-700 dark:bg-amber-950/20 dark:text-amber-200">
                                        <span class="font-semibold">{{ __('Set price') }}</span>
                                        <span class="block text-xs opacity-70">{{ __('Currently entered at billing') }}</span>
                                    </button>
                                @endif
                            </div>

                            <div class="space-y-2">
                                <div class="grid grid-cols-2 gap-2">
                                    <button type="button"
                                            wire:click="toggleServiceActive({{ $service->id }})"
                                            class="rounded-lg border px-3 py-2 text-start text-xs transition {{ $service->is_active ? 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/30 dark:text-emerald-300' : 'border-zinc-200 bg-zinc-50 text-zinc-500 dark:border-zinc-700 dark:bg-zinc-900' }}">
                                        <span class="block font-semibold">{{ $service->is_active ? __('Active') : __('Inactive') }}</span>
                                        <span class="opacity-70">{{ $service->is_active ? __('Shown in POS') : __('Hidden from POS') }}</span>
                                    </button>

                                    <button type="button"
                                            wire:click="toggleServiceWebsite({{ $service->id }})"
                                            class="rounded-lg border px-3 py-2 text-start text-xs transition {{ $service->show_on_website ? 'border-sky-200 bg-sky-50 text-sky-800 dark:border-sky-900 dark:bg-sky-950/30 dark:text-sky-300' : 'border-zinc-200 bg-zinc-50 text-zinc-500 dark:border-zinc-700 dark:bg-zinc-900' }}">
                                        <span class="block font-semibold">{{ __('Website') }}</span>
                                        <span class="opacity-70">{{ $service->show_on_website ? __('Visible') : __('Hidden') }}</span>
                                    </button>
                                </div>

                                <div class="flex justify-end gap-1">
                                    <flux:button wire:click="createVariant({{ $service->id }})" size="xs" variant="ghost" icon="plus">{{ __('Variant') }}</flux:button>
                                    <flux:button wire:click="editService({{ $service->id }})" size="xs" variant="ghost" icon="pencil-square">{{ __('Edit details') }}</flux:button>
                                </div>
                            </div>
                        </div>

                        @if($service->variants->isNotEmpty())
                            <div class="mt-4 overflow-hidden rounded-xl border border-zinc-100 dark:border-zinc-700">
                                <div class="grid grid-cols-[minmax(0,1fr)_110px_90px_125px] bg-zinc-50 px-3 py-2 text-[10px] font-semibold uppercase tracking-[0.1em] text-zinc-400 dark:bg-zinc-900">
                                    <span>{{ __('Variant') }}</span>
                                    <span class="text-end">{{ __('Price') }}</span>
                                    <span class="text-end">{{ __('Min qty') }}</span>
                                    <span></span>
                                </div>

                                @foreach($service->variants as $variant)
                                    <div class="grid grid-cols-[minmax(0,1fr)_110px_90px_125px] items-center border-t border-zinc-100 px-3 py-2.5 text-sm dark:border-zinc-700 {{ $variant->is_active ? '' : 'opacity-50' }}">
                                        <div class="truncate font-medium {{ $variant->is_active ? '' : 'line-through' }}">{{ $variant->name }}</div>
                                        <div class="text-end font-semibold tabular-nums">{{ money($variant->unit_price) }}</div>
                                        <div class="text-end tabular-nums text-zinc-500">{{ qty($variant->min_quantity) }}</div>
                                        <div class="flex justify-end gap-1">
                                            <flux:button
                                                wire:click="toggleVariantActive({{ $variant->id }})"
                                                size="xs"
                                                variant="ghost"
                                                :icon="$variant->is_active ? 'eye' : 'eye-slash'"
                                                :title="$variant->is_active ? __('Hide from billing') : __('Activate in billing')"
                                            />
                                            <flux:button wire:click="editVariant({{ $variant->id }})" size="xs" variant="ghost" icon="pencil-square" />
                                            <flux:button
                                                wire:click="deleteVariant({{ $variant->id }})"
                                                wire:confirm="{{ __('Remove this price variant?') }}"
                                                size="xs"
                                                variant="ghost"
                                                icon="trash"
                                            />
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </article>
                @empty
                    <div class="p-6">
                        <x-empty-state icon="clipboard-document-list" :title="$search ? __('No services match') : __('No services match this filter')">
                            @if($priceFilter !== 'all')
                                <flux:button wire:click="$set('priceFilter', 'all')" size="sm">{{ __('Show all') }}</flux:button>
                            @else
                                <flux:button wire:click="createService" icon="plus" size="sm" variant="primary">{{ __('Add service') }}</flux:button>
                            @endif
                        </x-empty-state>
                    </div>
                @endforelse
            </div>
        </section>
    </div>

    {{-- Quick price modal --}}
    <flux:modal name="quick-price-form" class="w-full max-w-sm">
        <form wire:submit="savePrice" class="space-y-5">
            <div>
                <flux:heading size="lg">{{ __('Update base price') }}</flux:heading>
                <flux:text class="mt-1 text-sm">{{ __('Leave blank only when the amount genuinely changes from customer to customer.') }}</flux:text>
            </div>

            <flux:input
                wire:model="priceValue"
                :label="__('Price (₹)')"
                type="number"
                step="0.01"
                min="0"
                :placeholder="__('Blank = ask at billing')"
                autofocus
            />

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save price') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Category modal --}}
    <flux:modal name="category-form" class="w-full max-w-md">
        <form wire:submit="saveCategory" class="space-y-5">
            <flux:heading size="lg">{{ $catEditingId ? __('Edit category') : __('New category') }}</flux:heading>
            <flux:input wire:model="catName" :label="__('Name')" required autofocus />
            <flux:textarea wire:model="catDescription" :label="__('Description (shown on website)')" rows="2" />
            <flux:switch wire:model="catActive" :label="__('Active')" />
            <flux:switch wire:model="catOnWebsite" :label="__('Show on website')" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Service modal --}}
    <flux:modal name="service-form" class="w-full max-w-lg">
        <form wire:submit="saveService" class="space-y-5">
            <div>
                <flux:heading size="lg">{{ $svcEditingId ? __('Edit service') : __('New service') }}</flux:heading>
                <flux:text class="mt-1 text-sm">{{ __('Use this form for name, category, unit and website details. Daily price changes can be done directly from the list.') }}</flux:text>
            </div>

            <flux:select wire:model="svcCategoryId" :label="__('Category')">
                @foreach($categories as $cat)
                    <flux:select.option :value="$cat->id">{{ $cat->name }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:input wire:model="svcName" :label="__('Service name')" required autofocus />

            <div class="grid gap-4 sm:grid-cols-3">
                <flux:input wire:model="svcCode" :label="__('Code (optional)')" placeholder="BW-A4" />
                <flux:select wire:model="svcUnit" :label="__('Unit')">
                    @foreach($units as $u)
                        <flux:select.option :value="$u->abbreviation">{{ $u->name }} ({{ $u->abbreviation }})</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="svcPrice" :label="__('Base price (₹)')" type="number" step="0.01" min="0" :placeholder="__('blank = ask')" />
            </div>

            <flux:textarea wire:model="svcDescription" :label="__('Description')" rows="2" />

            <div class="grid grid-cols-2 gap-4">
                <flux:switch wire:model="svcActive" :label="__('Active in billing')" />
                <flux:switch wire:model="svcOnWebsite" :label="__('Show on website')" />
            </div>

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Variant modal --}}
    <flux:modal name="variant-form" class="w-full max-w-md">
        <form wire:submit="saveVariant" class="space-y-5">
            <flux:heading size="lg">{{ $varEditingId ? __('Edit price variant') : __('New price variant') }}</flux:heading>
            <flux:text class="text-sm">{{ __('Use variants for size, type or quantity slabs, e.g. A4, ID Card, With Lamination.') }}</flux:text>

            <flux:input wire:model="varName" :label="__('Variant name')" required autofocus />

            <div class="grid grid-cols-2 gap-4">
                <flux:input wire:model="varPrice" :label="__('Unit price (₹)')" type="number" step="0.01" min="0" required />
                <flux:input wire:model="varMinQty" :label="__('Minimum quantity')" type="number" step="0.001" min="0.001" />
            </div>

            <flux:switch wire:model="varActive" :label="__('Active in billing')" />

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>

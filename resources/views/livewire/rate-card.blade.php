<div>
    <x-page-header :title="__('Rate card')" :subtitle="__('Every price the counter can quote. Prices are set in Services & prices; nothing here is editable.')">
        <flux:button :href="route('print.rate-card')" size="sm" icon="printer" target="_blank">{{ __('Print A4 card') }}</flux:button>
        @can('settings')
            <flux:button :href="route('config.catalogue')" size="sm" variant="ghost" icon="pencil-square" wire:navigate>{{ __('Edit prices') }}</flux:button>
        @endcan
    </x-page-header>

    <div class="mb-4 flex flex-wrap items-center gap-3">
        <div class="w-full sm:w-96">
            <flux:input wire:model.live.debounce.250ms="search" icon="magnifying-glass" :placeholder="__('Search a service, e.g. lamination, PAN, passport photo')" autofocus clearable />
        </div>
        @if($counts['unpriced'] > 0)
            <flux:badge color="amber" size="sm">{{ trans_choice(':n service without a price|:n services without a price', $counts['unpriced'], ['n' => $counts['unpriced']]) }}</flux:badge>
        @endif
    </div>

    @if($categories->isEmpty())
        <x-empty-state icon="currency-rupee" :title="$search !== '' ? __('No service matches “:q”', ['q' => $search]) : __('No active services yet')" :description="__('Add services and prices under Settings → Services & prices.')" />
    @else
        <div class="columns-1 gap-4 lg:columns-2 2xl:columns-3">
            @foreach($categories as $category)
                <section class="kdh-card mb-4 break-inside-avoid p-0" wire:key="cat-{{ $category->id }}">
                    <header class="flex items-center justify-between border-b border-zinc-100 px-4 py-3 dark:border-zinc-700">
                        <h2 class="font-display font-extrabold">{{ $category->name }}</h2>
                        <span class="text-xs text-zinc-500">{{ $category->services->count() }}</span>
                    </header>
                    <ul class="divide-y divide-zinc-100 dark:divide-zinc-700">
                        @foreach($category->services as $service)
                            <li class="px-4 py-2.5" wire:key="svc-{{ $service->id }}">
                                <div class="flex items-baseline justify-between gap-3">
                                    <div class="min-w-0">
                                        <span class="font-medium">{{ $service->name }}</span>
                                        @if($service->description)<span class="block truncate text-xs text-zinc-500">{{ $service->description }}</span>@endif
                                    </div>
                                    <div class="shrink-0 text-right">
                                        @if($service->default_price !== null)
                                            <span class="kdh-money font-semibold">{{ money($service->default_price) }}</span>
                                            <span class="text-xs text-zinc-500">/ {{ $service->unit }}</span>
                                        @elseif($service->variants->isEmpty())
                                            <span class="text-xs font-medium text-amber-700 dark:text-amber-400">{{ __('Price at counter') }}</span>
                                        @endif
                                    </div>
                                </div>
                                @if($service->variants->isNotEmpty())
                                    <ul class="mt-1 space-y-0.5 ps-3 text-sm">
                                        @foreach($service->variants as $variant)
                                            <li class="flex items-baseline justify-between gap-3 text-zinc-600 dark:text-zinc-300">
                                                <span>{{ $variant->name }}@if((float) $variant->min_quantity > 1) <span class="text-xs text-zinc-400">({{ __('min :n', ['n' => qty($variant->min_quantity)]) }})</span>@endif</span>
                                                <span class="kdh-money">{{ money($variant->unit_price) }}</span>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </div>
    @endif
</div>

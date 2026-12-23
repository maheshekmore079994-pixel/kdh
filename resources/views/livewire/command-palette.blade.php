<div
    x-data="{
        isOpen: false,
        idx: 0,
        open() {
            this.isOpen = true;
            this.idx = 0;
            this.$nextTick(() => { this.$refs.input.focus(); this.$refs.input.select(); this.paint(); });
        },
        close() { this.isOpen = false; },
        items() { return this.$refs.list ? [...this.$refs.list.querySelectorAll('[data-palette-item]')] : []; },
        paint() { this.items().forEach((el, i) => el.classList.toggle('is-active', i === this.idx)); },
        move(step) {
            const list = this.items();
            if (! list.length) return;
            this.idx = (this.idx + step + list.length) % list.length;
            this.paint();
            list[this.idx].scrollIntoView({ block: 'nearest' });
        },
        go() {
            const list = this.items();
            const target = list[this.idx] || list[0];
            if (target) target.click();
        },
        slash(event) {
            const t = event.target;
            if (['INPUT', 'TEXTAREA', 'SELECT'].includes(t.tagName) || t.isContentEditable) return;
            event.preventDefault();
            this.open();
        },
    }"
    x-on:kdh-palette-open.window="open()"
    x-on:keydown.window.prevent.ctrl.k="open()"
    x-on:keydown.window.prevent.meta.k="open()"
    x-on:keydown.window.slash="slash($event)"
    x-on:keydown.escape.window="close()"
    x-on:livewire:navigated.window="close()"
    x-on:kdh-palette-updated.window="idx = 0; $nextTick(() => paint())"
    class="kdh-no-print"
>
    <template x-teleport="body">
        <div x-show="isOpen" x-cloak x-transition.opacity.duration.150ms
             class="fixed inset-0 z-[60] flex items-start justify-center bg-ink/60 p-4 pt-[8vh] backdrop-blur-[2px] sm:pt-[12vh]"
             x-on:click.self="close()" role="dialog" aria-modal="true" aria-label="{{ __('Search') }}">
            <div class="flex max-h-[76vh] w-full max-w-2xl flex-col overflow-hidden rounded-2xl bg-white shadow-float ring-1 ring-black/5 dark:bg-zinc-900 dark:ring-white/10"
                 x-on:keydown.arrow-down.prevent="move(1)" x-on:keydown.arrow-up.prevent="move(-1)" x-on:keydown.enter.prevent="go()">
                <div class="flex items-center gap-3 border-b border-zinc-100 px-4 dark:border-zinc-800">
                    <flux:icon.magnifying-glass class="size-5 shrink-0 text-zinc-400" />
                    <input x-ref="input" type="text" wire:model.live.debounce.150ms="q" x-on:input="idx = 0"
                           placeholder="{{ __('Mobile number, customer, job no., bill no., page…') }}"
                           class="h-14 min-w-0 flex-1 bg-transparent text-base text-zinc-900 outline-none placeholder:text-zinc-400 dark:text-white" autocomplete="off" spellcheck="false" />
                    <div wire:loading.delay class="text-xs text-zinc-400">{{ __('Searching…') }}</div>
                    <x-kbd class="hidden text-zinc-500 sm:inline-flex">Esc</x-kbd>
                </div>

                <div x-ref="list" class="min-h-0 flex-1 overflow-y-auto p-2" wire:key="palette-{{ md5($q) }}" x-init="$dispatch('kdh-palette-updated')">
                    @if($q === '')
                        <div class="kdh-eyebrow px-3 pb-1 pt-2">{{ __('Quick actions') }}</div>
                        <div class="grid gap-1 sm:grid-cols-2">
                            @can('billing')
                                <a data-palette-item href="{{ route('pos') }}" wire:navigate x-on:click="close()" class="kdh-palette-item is-active"><flux:icon.banknotes class="size-4 text-gold-600" /> {{ __('New bill') }}</a>
                            @endcan
                            @can('jobs')
                                <a data-palette-item href="{{ route('jobs.create') }}" wire:navigate x-on:click="close()" class="kdh-palette-item"><flux:icon.briefcase class="size-4 text-gold-600" /> {{ __('New job') }}</a>
                                <a data-palette-item href="{{ route('scan-print.index') }}" x-on:click="close()" class="kdh-palette-item"><flux:icon.printer class="size-4 text-gold-600" /> {{ __('Scan & Print orders') }}</a>
                            @endcan
                            @can('customers')
                                <a data-palette-item href="{{ route('customers.index', ['new' => 1]) }}" wire:navigate x-on:click="close()" class="kdh-palette-item"><flux:icon.user-plus class="size-4 text-gold-600" /> {{ __('Add customer') }}</a>
                            @endcan
                            @can('expenses')
                                <a data-palette-item href="{{ route('expenses.index', ['new' => 1]) }}" wire:navigate x-on:click="close()" class="kdh-palette-item"><flux:icon.receipt-percent class="size-4 text-gold-600" /> {{ __('Add expense') }}</a>
                            @endcan
                            <a data-palette-item href="{{ route('knowledge.index') }}" wire:navigate x-on:click="close()" class="kdh-palette-item"><flux:icon.book-open class="size-4 text-gold-600" /> {{ __('Service Help') }}</a>
                        </div>
                        <p class="px-3 pb-2 pt-4 text-xs text-zinc-500">{{ __('Tip: type a 10-digit mobile to open the customer with their dues and last jobs. Press / anywhere to search.') }}</p>
                    @else
                        @php($first = true)
                        @if($customers->isNotEmpty())
                            <div class="kdh-eyebrow px-3 pb-1 pt-2">{{ __('Customers') }}</div>
                            @foreach($customers as $row)
                                @php($c = $row['model'])
                                <a data-palette-item href="{{ route('customers.show', $c) }}" wire:navigate x-on:click="close()" class="kdh-palette-item {{ $first ? 'is-active' : '' }}">
                                    <span class="grid size-8 shrink-0 place-items-center rounded-full bg-zinc-100 text-xs font-bold text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">{{ mb_strtoupper(mb_substr($c->name, 0, 1)) }}</span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate font-semibold">{{ $c->name }}</span>
                                        <span class="block truncate text-xs text-zinc-500">{{ $c->mobile }}</span>
                                    </span>
                                    @if(bccomp($row['due'], '0', 2) > 0)
                                        <span class="kdh-money text-xs font-bold text-amber-600">{{ __('Due') }} {{ money($row['due']) }}</span>
                                    @else
                                        <span class="text-xs text-zinc-400">{{ __('No dues') }}</span>
                                    @endif
                                </a>
                                @php($first = false)
                            @endforeach
                        @endif

                        @if($canAddCustomer)
                            <a data-palette-item href="{{ route('customers.index', ['new' => 1, 'mobile' => preg_replace('/\D/', '', $q)]) }}" wire:navigate x-on:click="close()" class="kdh-palette-item {{ $first ? 'is-active' : '' }}">
                                <flux:icon.user-plus class="size-4 text-gold-600" />
                                <span class="flex-1">{{ __('Add new customer with mobile :m', ['m' => preg_replace('/\D/', '', $q)]) }}</span>
                            </a>
                            @php($first = false)
                        @endif

                        @if($jobs->isNotEmpty())
                            <div class="kdh-eyebrow px-3 pb-1 pt-3">{{ __('Jobs') }}</div>
                            @foreach($jobs as $job)
                                <a data-palette-item href="{{ route('jobs.show', $job) }}" wire:navigate x-on:click="close()" class="kdh-palette-item {{ $first ? 'is-active' : '' }}">
                                    <flux:icon.briefcase class="size-4 shrink-0 text-zinc-400" />
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate"><span class="font-semibold">{{ $job->job_number }}</span> · {{ $job->title }}</span>
                                        <span class="block truncate text-xs text-zinc-500">{{ $job->customer?->name }} · {{ $job->received_at->format('d M') }}</span>
                                    </span>
                                    <flux:badge size="sm" :color="$job->status->color()">{{ $job->status->label() }}</flux:badge>
                                </a>
                                @php($first = false)
                            @endforeach
                        @endif

                        @if($invoices->isNotEmpty())
                            <div class="kdh-eyebrow px-3 pb-1 pt-3">{{ __('Bills') }}</div>
                            @foreach($invoices as $inv)
                                <a data-palette-item href="{{ route('invoices.show', $inv) }}" wire:navigate x-on:click="close()" class="kdh-palette-item {{ $first ? 'is-active' : '' }}">
                                    <flux:icon.document-text class="size-4 shrink-0 text-zinc-400" />
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate"><span class="font-semibold">{{ $inv->invoice_number }}</span> · {{ $inv->customer?->name ?? __('Walk-in') }}</span>
                                        <span class="block truncate text-xs text-zinc-500">{{ $inv->invoice_date->format('d M Y') }} · {{ money($inv->total) }}</span>
                                    </span>
                                    <flux:badge size="sm" :color="$inv->status->color()">{{ $inv->status->label() }}</flux:badge>
                                </a>
                                @php($first = false)
                            @endforeach
                        @endif

                        @if($services->isNotEmpty())
                            <div class="kdh-eyebrow px-3 pb-1 pt-3">{{ __('Add to a new bill') }}</div>
                            @foreach($services as $service)
                                @if($service->variants->isEmpty())
                                    <a data-palette-item href="{{ route('pos', ['service' => $service->id]) }}" wire:navigate x-on:click="close()" class="kdh-palette-item {{ $first ? 'is-active' : '' }}">
                                        <flux:icon.banknotes class="size-4 shrink-0 text-zinc-400" />
                                        <span class="flex-1 truncate">{{ $service->name }}</span>
                                        <span class="kdh-money text-xs text-zinc-500">{{ $service->default_price !== null ? money($service->default_price).' / '.$service->unit : __('Manual price') }}</span>
                                    </a>
                                    @php($first = false)
                                @else
                                    @foreach($service->variants->take(3) as $variant)
                                        <a data-palette-item href="{{ route('pos', ['service' => $service->id, 'variant' => $variant->id]) }}" wire:navigate x-on:click="close()" class="kdh-palette-item {{ $first ? 'is-active' : '' }}">
                                            <flux:icon.banknotes class="size-4 shrink-0 text-zinc-400" />
                                            <span class="flex-1 truncate">{{ $service->name }} <span class="text-zinc-500">– {{ $variant->name }}</span></span>
                                            <span class="kdh-money text-xs text-zinc-500">{{ money($variant->unit_price) }} / {{ $service->unit }}</span>
                                        </a>
                                        @php($first = false)
                                    @endforeach
                                @endif
                            @endforeach
                        @endif

                        @if($pages->isNotEmpty())
                            <div class="kdh-eyebrow px-3 pb-1 pt-3">{{ __('Go to') }}</div>
                            @foreach($pages as $page)
                                <a data-palette-item href="{{ route($page['route'], $page['params'] ?? []) }}" @if($page['route'] !== 'scan-print.index') wire:navigate @endif x-on:click="close()" class="kdh-palette-item {{ $first ? 'is-active' : '' }}">
                                    <flux:icon :name="$page['icon']" class="size-4 shrink-0 text-zinc-400" />
                                    <span class="flex-1">{{ $page['label'] }}</span>
                                </a>
                                @php($first = false)
                            @endforeach
                        @endif

                        @if($first)
                            <div class="px-3 py-10 text-center">
                                <div class="font-display font-bold text-zinc-900 dark:text-white">{{ __('Nothing found for “:q”', ['q' => $q]) }}</div>
                                <p class="mt-1 text-sm text-zinc-500">{{ __('Try the mobile number, the job or bill number, or a page name.') }}</p>
                            </div>
                        @endif
                    @endif
                </div>

                <div class="flex items-center justify-between gap-3 border-t border-zinc-100 px-4 py-2 text-[11px] text-zinc-500 dark:border-zinc-800">
                    <span class="flex items-center gap-2"><x-kbd>↑↓</x-kbd> {{ __('move') }} <x-kbd>Enter</x-kbd> {{ __('open') }}</span>
                    <span>{{ setting('business.name', config('app.name')) }}</span>
                </div>
            </div>
        </div>
    </template>
</div>

<div class="flex flex-col gap-6">
    <x-page-header :title="$greeting.', '.$firstName" :eyebrow="$start->isSameDay($end) ? $start->format('l, d M Y') : $start->format('d M Y').' – '.$end->format('d M Y')">
        <flux:select wire:model.live="period" size="sm" class="min-w-40">
            <flux:select.option value="today">{{ __('Today') }}</flux:select.option>
            <flux:select.option value="yesterday">{{ __('Yesterday') }}</flux:select.option>
            <flux:select.option value="week">{{ __('This week') }}</flux:select.option>
            <flux:select.option value="month">{{ __('This month') }}</flux:select.option>
            <flux:select.option value="last_month">{{ __('Last month') }}</flux:select.option>
            <flux:select.option value="year">{{ __('This year') }}</flux:select.option>
            <flux:select.option value="custom">{{ __('Custom range') }}</flux:select.option>
        </flux:select>
        @if($period === 'custom')
            <flux:input type="date" wire:model.live="from" size="sm" />
            <flux:input type="date" wire:model.live="to" size="sm" />
        @endif
    </x-page-header>

    {{-- Counter-first quick actions: big targets, one tap each --}}
    <div class="grid grid-cols-2 gap-3 md:grid-cols-4 xl:grid-cols-5">
        @can('billing')
            <a href="{{ route('pos') }}" wire:navigate class="group flex flex-col gap-3 rounded-2xl bg-ink p-4 text-white shadow-float ring-1 ring-black/10 transition hover:-translate-y-0.5">
                <span class="grid size-9 place-items-center rounded-xl bg-gold-400 text-ink"><flux:icon.banknotes class="size-5" /></span>
                <span>
                    <span class="block font-display text-base font-extrabold">{{ __('New bill') }}</span>
                    <span class="block text-xs text-zinc-400">{{ __('Walk-in or customer') }}</span>
                </span>
            </a>
        @endcan
        @can('jobs')
            <a href="{{ route('jobs.create') }}" wire:navigate class="kdh-tile">
                <span class="grid size-9 place-items-center rounded-xl bg-gold-50 text-gold-700 dark:bg-gold-900/40 dark:text-gold-300"><flux:icon.briefcase class="size-5" /></span>
                <span>
                    <span class="block font-display text-base font-extrabold">{{ __('New job') }}</span>
                    <span class="block text-xs text-zinc-500">{{ __('Work for later pickup') }}</span>
                </span>
            </a>
            <a href="{{ route('scan-print.index') }}" class="kdh-tile">
                <span class="flex items-start justify-between">
                    <span class="grid size-9 place-items-center rounded-xl bg-sky-50 text-sky-700 dark:bg-sky-950/40 dark:text-sky-300"><flux:icon.printer class="size-5" /></span>
                    @if($counts['scan_print_waiting'] > 0)
                        <flux:badge size="sm" color="sky">{{ $counts['scan_print_waiting'] }}</flux:badge>
                    @endif
                </span>
                <span>
                    <span class="block font-display text-base font-extrabold">{{ __('Scan & Print') }}</span>
                    <span class="block text-xs text-zinc-500">{{ $counts['scan_print_waiting'] > 0 ? trans_choice(':count upload waiting|:count uploads waiting', $counts['scan_print_waiting'], ['count' => $counts['scan_print_waiting']]) : __('Customer uploads') }}</span>
                </span>
            </a>
        @endcan
        @can('customers')
            <a href="{{ route('customers.index', ['new' => 1]) }}" wire:navigate class="kdh-tile">
                <span class="grid size-9 place-items-center rounded-xl bg-zinc-100 text-zinc-700 dark:bg-zinc-700 dark:text-zinc-200"><flux:icon.user-plus class="size-5" /></span>
                <span>
                    <span class="block font-display text-base font-extrabold">{{ __('Add customer') }}</span>
                    <span class="block text-xs text-zinc-500">{{ __('Name + mobile is enough') }}</span>
                </span>
            </a>
        @endcan
        @can('expenses')
            <a href="{{ route('expenses.index', ['new' => 1]) }}" wire:navigate class="kdh-tile">
                <span class="grid size-9 place-items-center rounded-xl bg-red-50 text-red-600 dark:bg-red-950/40 dark:text-red-300"><flux:icon.receipt-percent class="size-5" /></span>
                <span>
                    <span class="block font-display text-base font-extrabold">{{ __('Add expense') }}</span>
                    <span class="block text-xs text-zinc-500">{{ __('Paper, toner, rent, tea…') }}</span>
                </span>
            </a>
        @endcan
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        {{-- Needs attention: the operator's live to-do list --}}
        <x-panel class="xl:col-span-2" :title="__('Needs attention')" :subtitle="$queue->isEmpty() ? __('Nothing is waiting on you right now.') : trans_choice(':count item to act on|:count items to act on', $queue->count(), ['count' => $queue->count()])" icon="bell-alert" :padding="false">
            @if($queue->isEmpty())
                <x-empty-state icon="check-badge" :title="__('All clear')" :description="__('Overdue jobs, pickups, unpaid bills, Scan & Print uploads and low stock will show up here the moment they need you.')" compact class="m-4" />
            @else
                <ul class="divide-y divide-zinc-100 dark:divide-zinc-700">
                    @foreach($queue as $item)
                        <li class="flex items-center gap-3 px-4 py-3 sm:px-5" wire:key="attn-{{ $item['kind'] }}-{{ $loop->index }}">
                            <span class="size-2 shrink-0 rounded-full {{ match($item['severity']) { 'high' => 'bg-red-500', 'medium' => 'bg-amber-400', default => 'bg-zinc-300' } }}"></span>
                            <a href="{{ $item['url'] }}" @if($item['navigate']) wire:navigate @endif class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-semibold text-zinc-900 dark:text-white">{{ $item['title'] }}</span>
                                <span class="block truncate text-xs text-zinc-500">{{ $item['subtitle'] }}</span>
                            </a>
                            <flux:badge size="sm" :color="$item['badge_color']" class="hidden sm:inline-flex">{{ $item['badge'] }}</flux:badge>
                            @if($item['whatsapp'])
                                <flux:button :href="$item['whatsapp']" target="_blank" rel="noopener" size="xs" icon="chat-bubble-left-right" variant="ghost" :tooltip="__('WhatsApp')" />
                            @elseif($item['mobile'] && tel_link($item['mobile']))
                                <flux:button :href="tel_link($item['mobile'])" size="xs" icon="phone" variant="ghost" :tooltip="__('Call')" />
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-panel>

        {{-- Counter money for the selected period --}}
        <div class="flex flex-col gap-4">
            @if($sales && $receipts && $receiptBreakdown)
                <div>
                    <div class="kdh-eyebrow mb-2">{{ __('Counter summary') }}</div>
                    <div class="grid grid-cols-2 gap-3">
                        <x-stat-card :label="__('Sales')" :value="money($sales['total'])" :hint="__(':n invoices', ['n' => $sales['invoices']])" icon="document-text" color="gold" :href="$canBilling ? route('invoices.index') : null" />
                        <x-stat-card :label="__('Cash received')" :value="money($receiptBreakdown['cash'])" :hint="trans_choice(':count payment|:count payments', $receiptBreakdown['cash_count'], ['count' => $receiptBreakdown['cash_count']])" icon="banknotes" color="green" :href="$canBilling ? route('payments.index') : null" />
                        <x-stat-card :label="__('UPI received')" :value="money($receiptBreakdown['upi'])" :hint="trans_choice(':count payment|:count payments', $receiptBreakdown['upi_count'], ['count' => $receiptBreakdown['upi_count']])" icon="device-phone-mobile" color="blue" :href="$canBilling ? route('payments.index') : null" />
                        @if($dues !== null)
                            <x-stat-card :label="__('Customer dues')" :value="money($dues)" :hint="__('Outstanding on all bills')" icon="exclamation-triangle" :color="bccomp($dues, '0', 2) > 0 ? 'amber' : 'zinc'" :href="$canReports ? route('reports.show', 'customer-dues') : null" />
                        @endif
                    </div>
                </div>
            @endif

            @if($jobs)
                <div>
                    <div class="kdh-eyebrow mb-2">{{ __('Jobs') }}</div>
                    <div class="kdh-card divide-y divide-zinc-100 text-sm dark:divide-zinc-700">
                        <a href="{{ route('jobs.index', ['status' => 'open']) }}" wire:navigate class="flex items-center justify-between px-4 py-2.5 hover:bg-zinc-50 dark:hover:bg-zinc-700/40">
                            <span class="flex items-center gap-2"><flux:icon.clock class="size-4 text-amber-500" /> {{ __('Pending') }}</span>
                            <span class="kdh-money font-bold">{{ $jobs['pending'] }} @if($jobs['overdue'])<span class="ms-1 text-xs font-semibold text-red-600">{{ __(':n overdue', ['n' => $jobs['overdue']]) }}</span>@endif</span>
                        </a>
                        <a href="{{ route('jobs.index', ['status' => 'completed']) }}" wire:navigate class="flex items-center justify-between px-4 py-2.5 hover:bg-zinc-50 dark:hover:bg-zinc-700/40">
                            <span class="flex items-center gap-2"><flux:icon.check-circle class="size-4 text-leaf" /> {{ __('Ready for pickup') }}</span>
                            <span class="kdh-money font-bold">{{ $jobs['completed'] }}</span>
                        </a>
                        <a href="{{ route('jobs.index', ['status' => 'all']) }}" wire:navigate class="flex items-center justify-between px-4 py-2.5 hover:bg-zinc-50 dark:hover:bg-zinc-700/40">
                            <span class="flex items-center gap-2"><flux:icon.inbox-arrow-down class="size-4 text-zinc-400" /> {{ __('Received') }}</span>
                            <span class="kdh-money font-bold">{{ $jobs['received'] }}</span>
                        </a>
                        <a href="{{ route('jobs.index', ['status' => 'delivered']) }}" wire:navigate class="flex items-center justify-between px-4 py-2.5 hover:bg-zinc-50 dark:hover:bg-zinc-700/40">
                            <span class="flex items-center gap-2"><flux:icon.archive-box class="size-4 text-zinc-400" /> {{ __('Delivered') }}</span>
                            <span class="kdh-money font-bold">{{ $jobs['delivered'] }}</span>
                        </a>
                    </div>
                </div>
            @endif
        </div>
    </div>

    {{-- Admin / accounts detail --}}
    @if($canReports || $canExpenses)
        <div>
            <div class="kdh-eyebrow mb-2">{{ __('Business totals') }}</div>
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                @if($receipts)
                    <x-stat-card :label="__('Total receipts')" :value="money($receipts['total'])" :hint="collect($receipts['methods'])->map(fn($m) => $m['name'].' '.money($m['amount']))->join(' · ') ?: __('No payments received')" icon="currency-rupee" color="green" :href="$canBilling ? route('payments.index') : null" />
                @endif
                @if($expenses !== null)
                    <x-stat-card :label="__('Expenses')" :value="money($expenses)" icon="receipt-percent" color="red" :href="$canExpenses ? route('expenses.index') : null" />
                @endif
                @if($profit)
                    <x-stat-card :label="__('Profit estimate')" :value="money($profit['profit'])" :hint="__('Sales net of tax − product cost − expenses')" icon="chart-bar" :color="bccomp($profit['profit'], '0', 2) >= 0 ? 'green' : 'red'" :href="route('reports.show', 'profit-loss')" />
                @endif
            </div>
        </div>
    @endif

    @if($canBilling || $canInventory)
        <div class="grid gap-6 {{ $canBilling && $canInventory ? 'lg:grid-cols-3' : 'grid-cols-1' }}">
            @if($canBilling)
                <x-panel class="{{ $canInventory ? 'lg:col-span-2' : '' }}" :title="$canExpenses ? __('Recent transactions') : __('Recent billing')" icon="clock" :padding="false">
                    <x-slot:actions>
                        <flux:link :href="route('invoices.index')" class="text-sm" wire:navigate>{{ __('All invoices') }}</flux:link>
                    </x-slot:actions>
                    @if($activity->isEmpty())
                        <x-empty-state icon="document-text" :title="__('No transactions yet')" :description="__('Bills and payments will appear here as they are recorded.')" compact class="m-4" />
                    @else
                        <div class="divide-y divide-zinc-100 dark:divide-zinc-700">
                            @foreach($activity as $row)
                                <a href="{{ $row['url'] ?? '#' }}" class="flex items-center gap-3 px-5 py-2.5 text-sm hover:bg-zinc-50 dark:hover:bg-zinc-700/40" @if($row['url']) wire:navigate @endif>
                                    <flux:icon :name="match($row['type']) { 'invoice' => 'document-text', 'payment' => 'currency-rupee', default => 'receipt-percent' }" class="size-5 shrink-0 {{ match($row['type']) { 'invoice' => 'text-zinc-500', 'payment' => 'text-leaf', default => 'text-red-500' } }}" />
                                    <div class="min-w-0 flex-1">
                                        <div class="truncate font-medium text-zinc-900 dark:text-white">{{ $row['title'] }}</div>
                                        <div class="truncate text-xs text-zinc-500">{{ $row['subtitle'] }} · {{ $row['at']->format('d M, h:i A') }}</div>
                                    </div>
                                    @if($row['status'])
                                        <flux:badge size="sm" :color="$row['status']->color()">{{ $row['status']->label() }}</flux:badge>
                                    @endif
                                    <div class="kdh-money font-semibold {{ $row['type'] === 'expense' ? 'text-red-600' : 'text-zinc-900 dark:text-white' }}">
                                        {{ $row['type'] === 'expense' ? '−' : '' }}{{ money($row['amount']) }}
                                    </div>
                                </a>
                            @endforeach
                        </div>
                    @endif
                </x-panel>
            @endif

            @if($canInventory)
                <x-panel :title="__('Low stock')" icon="cube" :padding="false">
                    <x-slot:actions>
                        @if($lowStockCount > 0)
                            <flux:badge color="red" size="sm">{{ $lowStockCount }}</flux:badge>
                        @endif
                    </x-slot:actions>
                    @if($lowStock->isEmpty())
                        <p class="px-5 py-6 text-sm text-zinc-500">{{ __('All products are above their reorder level.') }}</p>
                    @else
                        <ul class="divide-y divide-zinc-100 text-sm dark:divide-zinc-700">
                            @foreach($lowStock as $product)
                                <li class="flex items-center justify-between gap-3 px-5 py-2.5">
                                    <a href="{{ route('products.show', $product) }}" class="truncate font-medium hover:underline" wire:navigate>{{ $product->name }}</a>
                                    <span class="kdh-money shrink-0 text-red-600">{{ qty($product->current_stock) }} {{ $product->unit }} <span class="text-zinc-400">/ {{ qty($product->reorder_level) }}</span></span>
                                </li>
                            @endforeach
                        </ul>
                        @if($lowStockCount > $lowStock->count())
                            <flux:link :href="route('products.index', ['filter' => 'low'])" class="block px-5 py-3 text-sm" wire:navigate>{{ __('View all :n low-stock products', ['n' => $lowStockCount]) }}</flux:link>
                        @endif
                    @endif
                </x-panel>
            @endif
        </div>
    @endif
</div>

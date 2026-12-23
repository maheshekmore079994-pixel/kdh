<div>
    <x-page-header :title="__('Jobs')" :subtitle="__('Work received for later pickup. Payment status comes from the linked bill.')">
        <div class="inline-flex rounded-lg border border-zinc-200 p-0.5 dark:border-zinc-700">
            <button type="button" wire:click="setView('list')" class="rounded-md px-2.5 py-1 text-xs font-semibold {{ $view === 'list' ? 'bg-ink text-white dark:bg-gold-300 dark:text-ink' : 'text-zinc-500' }}">{{ __('List') }}</button>
            <button type="button" wire:click="setView('board')" class="rounded-md px-2.5 py-1 text-xs font-semibold {{ $view === 'board' ? 'bg-ink text-white dark:bg-gold-300 dark:text-ink' : 'text-zinc-500' }}">{{ __('Board') }}</button>
        </div>
        <flux:button :href="route('jobs.create')" icon="plus" variant="primary" size="sm" wire:navigate>{{ __('New job') }}</flux:button>
    </x-page-header>

    @if($board !== null)
        <div class="mb-4 max-w-md">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Job no., customer, mobile, title')" size="sm" clearable />
        </div>
        <div class="grid gap-4 lg:grid-cols-3">
            @foreach([
                'pending' => [__('Pending'), __('Received, not started'), 'amber'],
                'processing' => [__('In progress'), __('Being worked on'), 'blue'],
                'completed' => [__('Ready for pickup'), __('Call the customer'), 'green'],
            ] as $column => [$label, $hint, $color])
                @php($items = $board[$column])
                <section class="rounded-2xl bg-zinc-100/70 p-3 dark:bg-zinc-800/60">
                    <header class="mb-3 flex items-center justify-between px-1">
                        <div>
                            <div class="font-display text-sm font-extrabold">{{ $label }}</div>
                            <div class="text-[11px] text-zinc-500">{{ $hint }}</div>
                        </div>
                        <flux:badge size="sm" :color="$color">{{ $items->count() }}</flux:badge>
                    </header>
                    <div class="space-y-2">
                        @forelse($items as $job)
                            @php($overdue = $job->status->isOpen() && $job->expected_at && $job->expected_at->isPast())
                            <article wire:key="card-{{ $job->id }}" class="kdh-card p-3 text-sm {{ $overdue ? 'border-red-300 dark:border-red-800' : '' }}">
                                <div class="flex items-start justify-between gap-2">
                                    <a href="{{ route('jobs.show', $job) }}" wire:navigate class="min-w-0">
                                        <div class="truncate font-semibold text-zinc-900 hover:underline dark:text-white">{{ $job->title }}</div>
                                        <div class="text-xs text-zinc-500">{{ $job->job_number }} · {{ $job->customer?->name }}</div>
                                    </a>
                                    <span class="kdh-money shrink-0 text-xs font-semibold">{{ money($job->total_amount) }}</span>
                                </div>
                                <div class="mt-2 flex flex-wrap items-center gap-1.5 text-[11px]">
                                    @if($job->expected_at)
                                        <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 {{ $overdue ? 'bg-red-50 font-semibold text-red-700 dark:bg-red-950/40 dark:text-red-300' : 'bg-zinc-100 text-zinc-600 dark:bg-zinc-700 dark:text-zinc-300' }}"><flux:icon.clock class="size-3" /> {{ $job->expected_at->isToday() ? __('Today').' '.$job->expected_at->format('h:i A') : $job->expected_at->format('d M, h:i A') }}</span>
                                    @endif
                                    @if($job->invoice)
                                        <flux:badge size="sm" :color="$job->invoice->status->color()">{{ $job->invoice->status->label() }}</flux:badge>
                                    @else
                                        <flux:badge size="sm" color="zinc">{{ __('Not billed') }}</flux:badge>
                                    @endif
                                    @if($job->unreturnedDocuments())
                                        <span class="inline-flex items-center gap-1 text-zinc-500" title="{{ __('Customer documents with the shop') }}"><flux:icon.document-check class="size-3" /> {{ $job->unreturnedDocuments() }}</span>
                                    @endif
                                </div>
                                <div class="mt-2 flex items-center justify-between gap-2 border-t border-zinc-100 pt-2 dark:border-zinc-700">
                                    <span class="truncate text-[11px] text-zinc-400">{{ $job->assignee?->name ?? __('Unassigned') }}</span>
                                    <div class="flex gap-1">
                                        @if($job->status === \App\Enums\JobStatus::Pending)
                                            <flux:button wire:click="setStatus({{ $job->id }}, 'processing')" size="xs" variant="ghost">{{ __('Start') }}</flux:button>
                                        @endif
                                        @if($job->status->isOpen())
                                            <flux:button wire:click="setStatus({{ $job->id }}, 'completed')" size="xs" variant="filled">{{ __('Ready') }}</flux:button>
                                        @endif
                                        @if($job->status === \App\Enums\JobStatus::Completed)
                                            @if(whatsapp_link($job->customer?->mobile))
                                                <flux:button :href="app(\App\Services\ShareMessageService::class)->jobUrl($job)" target="_blank" rel="noopener" size="xs" variant="ghost" icon="chat-bubble-left-right" :tooltip="__('WhatsApp: ready for pickup')" />
                                            @endif
                                            <flux:button wire:click="setStatus({{ $job->id }}, 'delivered')" size="xs" variant="primary" wire:confirm="{{ __('Hand over :n to :c?', ['n' => $job->job_number, 'c' => $job->customer?->name]) }}">{{ __('Delivered') }}</flux:button>
                                        @endif
                                    </div>
                                </div>
                            </article>
                        @empty
                            <div class="rounded-xl border border-dashed border-zinc-300 px-3 py-6 text-center text-xs text-zinc-400 dark:border-zinc-700">{{ __('Nothing here') }}</div>
                        @endforelse
                    </div>
                </section>
            @endforeach
        </div>
    @else
        <div class="mb-4 grid gap-3 sm:grid-cols-4">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Job no., customer, mobile, title')" size="sm" clearable />
            <flux:select wire:model.live="status" size="sm">
                <flux:select.option value="open">{{ __('Open (pending + in progress)') }}</flux:select.option>
                <flux:select.option value="overdue">{{ __('Overdue') }}</flux:select.option>
                @foreach($statuses as $s)<flux:select.option :value="$s->value">{{ $s->label() }}</flux:select.option>@endforeach
                <flux:select.option value="all">{{ __('All') }}</flux:select.option>
            </flux:select>
            <flux:input type="date" wire:model.live="from" size="sm" />
            <flux:input type="date" wire:model.live="to" size="sm" />
        </div>

        <div class="kdh-card overflow-hidden">
            <flux:table :paginate="$jobs">
                <flux:table.columns>
                    <flux:table.column>{{ __('Job') }}</flux:table.column>
                    <flux:table.column>{{ __('Customer') }}</flux:table.column>
                    <flux:table.column>{{ __('Work') }}</flux:table.column>
                    <flux:table.column>{{ __('Promised') }}</flux:table.column>
                    <flux:table.column class="text-end">{{ __('Amount') }}</flux:table.column>
                    <flux:table.column>{{ __('Payment') }}</flux:table.column>
                    <flux:table.column>{{ __('Status') }}</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @forelse($jobs as $job)
                        @php($overdue = $job->status->isOpen() && $job->expected_at && $job->expected_at->isPast())
                        <flux:table.row :key="$job->id">
                            <flux:table.cell>
                                <a href="{{ route('jobs.show', $job) }}" class="font-medium text-zinc-900 hover:underline dark:text-white" wire:navigate>{{ $job->job_number }}</a>
                                <div class="text-xs text-zinc-500">{{ $job->received_at->format('d M, h:i A') }}</div>
                            </flux:table.cell>
                            <flux:table.cell>{{ $job->customer?->name }}<div class="kdh-money text-xs text-zinc-500">{{ $job->customer?->mobile }}</div></flux:table.cell>
                            <flux:table.cell class="max-w-xs"><div class="truncate">{{ $job->title }}</div>@if($job->assignee)<div class="text-xs text-zinc-500">{{ $job->assignee->name }}</div>@endif</flux:table.cell>
                            <flux:table.cell class="whitespace-nowrap {{ $overdue ? 'font-medium text-red-600' : '' }}">{{ $job->expected_at?->format('d M, h:i A') ?? '—' }}</flux:table.cell>
                            <flux:table.cell class="kdh-money text-end">{{ money($job->total_amount) }}</flux:table.cell>
                            <flux:table.cell>
                                @if($job->invoice)
                                    <flux:badge size="sm" :color="$job->invoice->status->color()">{{ $job->invoice->status->label() }}</flux:badge>
                                @else
                                    <flux:badge size="sm" color="zinc">{{ __('Not billed') }}</flux:badge>
                                @endif
                            </flux:table.cell>
                            <flux:table.cell><flux:badge size="sm" :color="$job->status->color()">{{ $job->status->label() }}</flux:badge></flux:table.cell>
                            <flux:table.cell class="whitespace-nowrap text-end">
                                @foreach($job->status->allowedTransitions() as $next)
                                    @if(in_array($next, [\App\Enums\JobStatus::Processing, \App\Enums\JobStatus::Completed, \App\Enums\JobStatus::Delivered], true))
                                        <flux:button wire:click="setStatus({{ $job->id }}, '{{ $next->value }}')" size="xs" variant="ghost" :wire:confirm="$next === \App\Enums\JobStatus::Delivered ? __('Hand over :n to :c?', ['n' => $job->job_number, 'c' => $job->customer?->name]) : null">{{ $next->label() }}</flux:button>
                                    @endif
                                @endforeach
                                <flux:button :href="route('jobs.show', $job)" size="xs" variant="ghost" icon="eye" wire:navigate />
                            </flux:table.cell>
                        </flux:table.row>
                    @empty
                        <flux:table.row><flux:table.cell colspan="8"><x-empty-state icon="briefcase" :title="__('No jobs found')" :description="__('Jobs are work you hand back later: applications, bulk prints, lamination batches.')" class="border-0"><flux:button :href="route('jobs.create')" variant="primary" size="sm" wire:navigate>{{ __('Create a job') }}</flux:button></x-empty-state></flux:table.cell></flux:table.row>
                    @endforelse
                </flux:table.rows>
            </flux:table>
        </div>
    @endif
</div>

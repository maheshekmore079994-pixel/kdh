<div>
    @php($overdue = $job->status->isOpen() && $job->expected_at && $job->expected_at->isPast())
    @php($unreturned = $job->unreturnedDocuments())
    @php($due = $job->invoice && ! $job->invoice->isCancelled() ? $job->invoice->balance_due : null)
    @php($waReady = $share->jobUrl($job, 'ready'))
    @php($waReceived = $share->jobUrl($job, 'received'))

    <x-page-header :title="$job->job_number" :eyebrow="$job->title" :back-href="route('jobs.index')" :back-label="__('Jobs')">
        <flux:badge :color="$job->status->color()" size="lg">{{ $job->status->label() }}</flux:badge>
        @foreach($transitions as $next)
            @if($next === \App\Enums\JobStatus::Cancelled)
                <flux:modal.trigger name="cancel-job"><flux:button size="sm" variant="ghost" icon="x-circle">{{ __('Cancel job') }}</flux:button></flux:modal.trigger>
            @elseif($next === \App\Enums\JobStatus::Delivered)
                @php($warnings = array_filter([
                    $unreturned ? trans_choice(':count document has not been returned to the customer.|:count documents have not been returned to the customer.', $unreturned, ['count' => $unreturned]) : null,
                    $due !== null && bccomp($due, '0', 2) > 0 ? __(':amount is still due on this job.', ['amount' => money($due)]) : null,
                    ! $job->invoice ? __('This job has not been billed yet.') : null,
                ]))
                <flux:button wire:click="setStatus('delivered')" size="sm" variant="primary" icon="hand-raised" :wire:confirm="$warnings ? implode(' ', $warnings).' '.__('Hand over anyway?') : null">{{ __('Mark delivered') }}</flux:button>
            @else
                <flux:button wire:click="setStatus('{{ $next->value }}')" size="sm" :variant="$next === \App\Enums\JobStatus::Completed ? 'primary' : 'filled'">{{ __('Mark :s', ['s' => $next->label()]) }}</flux:button>
            @endif
        @endforeach
        <flux:dropdown>
            <flux:button size="sm" icon="ellipsis-horizontal" :aria-label="__('More')" />
            <flux:menu>
                <flux:menu.item :href="route('print.job', $job)" target="_blank" icon="printer">{{ __('Print job receipt') }}</flux:menu.item>
                <flux:menu.item :href="route('pdf.job', $job)" icon="arrow-down-tray">{{ __('Download receipt PDF') }}</flux:menu.item>
                @if($job->status->isOpen())<flux:menu.item :href="route('jobs.edit', $job)" icon="pencil-square" wire:navigate>{{ __('Edit job') }}</flux:menu.item>@endif
                @can('billing')<flux:menu.item :href="route('pos', ['customer' => $job->customer_id])" icon="banknotes" wire:navigate>{{ __('New bill for this customer') }}</flux:menu.item>@endcan
            </flux:menu>
        </flux:dropdown>
    </x-page-header>

    @if($overdue)
        <flux:callout variant="warning" icon="clock" class="mb-4"><flux:callout.text>{{ __('Promised by :d — the customer is waiting.', ['d' => $job->expected_at->format('d M Y, h:i A')]) }}</flux:callout.text></flux:callout>
    @endif
    @if($job->status === \App\Enums\JobStatus::Delivered && $due !== null && bccomp($due, '0', 2) > 0)
        <flux:callout variant="danger" icon="exclamation-triangle" class="mb-4"><flux:callout.text>{{ __('Delivered with :due still due.', ['due' => money($due)]) }}</flux:callout.text></flux:callout>
    @endif
    @if($job->status === \App\Enums\JobStatus::Delivered && $unreturned)
        <flux:callout variant="warning" icon="document-minus" class="mb-4"><flux:callout.text>{{ trans_choice(':count customer document is still marked as not returned.|:count customer documents are still marked as not returned.', $unreturned, ['count' => $unreturned]) }}</flux:callout.text></flux:callout>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            {{-- Customer strip --}}
            <x-panel :padding="false">
                <div class="flex flex-wrap items-center gap-3 px-5 py-4">
                    <span class="grid size-11 shrink-0 place-items-center rounded-full bg-gold-100 font-display text-base font-extrabold text-gold-800 dark:bg-gold-900/40 dark:text-gold-200">{{ mb_strtoupper(mb_substr($job->customer->name, 0, 1)) }}</span>
                    <div class="min-w-0 flex-1">
                        <a href="{{ route('customers.show', $job->customer) }}" wire:navigate class="font-display text-base font-bold hover:underline">{{ $job->customer->name }}</a>
                        <div class="kdh-money text-sm text-zinc-500">{{ $job->customer->mobile }}</div>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        @if(tel_link($job->customer->mobile))
                            <flux:button :href="tel_link($job->customer->mobile)" size="sm" variant="ghost" icon="phone">{{ __('Call') }}</flux:button>
                        @endif
                        @if($job->status === \App\Enums\JobStatus::Completed && $waReady)
                            <flux:button :href="$waReady" target="_blank" rel="noopener" size="sm" variant="primary" icon="chat-bubble-left-right">{{ __('WhatsApp: ready for pickup') }}</flux:button>
                        @elseif($job->status->isOpen() && $waReceived)
                            <flux:button :href="$waReceived" target="_blank" rel="noopener" size="sm" icon="chat-bubble-left-right">{{ __('WhatsApp: job received') }}</flux:button>
                        @endif
                    </div>
                </div>
            </x-panel>

            <x-panel :title="__('Work')" icon="briefcase">
                <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-zinc-500">{{ __('Service') }}</dt><dd class="font-medium">{{ $job->service?->name ?? __('Custom') }}@if($job->variant) – {{ $job->variant->name }}@endif</dd></div>
                    <div><dt class="text-zinc-500">{{ __('Quantity × price') }}</dt><dd class="kdh-money">{{ qty($job->quantity) }} × {{ money($job->unit_price) }} = <b>{{ money($job->total_amount) }}</b></dd></div>
                    <div><dt class="text-zinc-500">{{ __('Received') }}</dt><dd>{{ $job->received_at->format('d M Y, h:i A') }} · {{ $job->creator?->name }}</dd></div>
                    <div><dt class="text-zinc-500">{{ __('Promised by') }}</dt><dd class="{{ $overdue ? 'font-semibold text-red-600' : '' }}">{{ $job->expected_at?->format('d M Y, h:i A') ?? '—' }}</dd></div>
                    <div><dt class="text-zinc-500">{{ __('Assigned to') }}</dt><dd>{{ $job->assignee?->name ?? __('Unassigned') }}</dd></div>
                    <div><dt class="text-zinc-500">{{ __('Delivered') }}</dt><dd>{{ $job->delivered_at?->format('d M Y, h:i A') ?? '—' }}</dd></div>
                </dl>
                @if($job->description)<div class="mt-4 whitespace-pre-line border-t border-zinc-100 pt-3 text-sm dark:border-zinc-700">{{ $job->description }}</div>@endif
                @if($job->notes)<div class="mt-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-200"><b>{{ __('Internal notes:') }}</b> {{ $job->notes }}</div>@endif
                @if($guide)
                    <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-zinc-100 pt-3 dark:border-zinc-700">
                        <flux:button :href="route('knowledge.index', ['guide' => $guide->id])" size="sm" variant="ghost" icon="book-open" wire:navigate>{{ __('Service Help: :t', ['t' => $guide->title]) }}</flux:button>
                        @if($guide->firstOfficialUrl())
                            <flux:button :href="$guide->firstOfficialUrl()" target="_blank" rel="noopener" size="sm" icon="arrow-top-right-on-square">{{ __('Open official portal') }}</flux:button>
                        @endif
                    </div>
                @endif
            </x-panel>

            <x-panel :title="__('Customer documents')" :subtitle="$job->checklist ? ($unreturned ? trans_choice(':count still with the shop|:count still with the shop', $unreturned, ['count' => $unreturned]) : __('Everything returned')) : __('Nothing was handed over, or it was not recorded.')" icon="document-check" :padding="false">
                @if($job->checklist)
                    <ul class="divide-y divide-zinc-100 dark:divide-zinc-700">
                        @foreach($job->checklist as $i => $item)
                            <li wire:key="check-{{ $i }}">
                                <button type="button" wire:click="toggleDocument({{ $i }})" class="flex w-full items-center gap-3 px-5 py-2.5 text-start text-sm hover:bg-zinc-50 dark:hover:bg-zinc-700/40">
                                    <span class="grid size-5 shrink-0 place-items-center rounded border {{ $item['returned'] ? 'border-leaf bg-leaf text-white' : 'border-zinc-300 dark:border-zinc-600' }}">@if($item['returned'])<flux:icon.check class="size-3.5" />@endif</span>
                                    <span class="flex-1 {{ $item['returned'] ? 'text-zinc-400 line-through' : 'font-medium' }}">{{ $item['label'] }}</span>
                                    <span class="text-xs text-zinc-400">{{ $item['returned'] ? __('Returned') : __('With shop') }}</span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="px-5 py-4 text-sm text-zinc-500">@if($job->status->isOpen())<a href="{{ route('jobs.edit', $job) }}" wire:navigate class="underline">{{ __('Add the documents received') }}</a> {{ __('so nothing is forgotten at pickup.') }}@else — @endif</p>
                @endif
            </x-panel>

            <x-panel :title="__('Status history')" icon="clock">
                <ol class="space-y-2 text-sm">
                    @foreach($job->histories->reverse() as $h)
                        <li class="flex items-start gap-3">
                            <flux:badge size="sm" :color="\App\Enums\JobStatus::from($h->to_status)->color()">{{ \App\Enums\JobStatus::from($h->to_status)->label() }}</flux:badge>
                            <div><div>{{ $h->created_at->format('d M Y, h:i A') }} · {{ $h->user?->name }}</div>@if($h->note)<div class="text-zinc-500">{{ $h->note }}</div>@endif</div>
                        </li>
                    @endforeach
                </ol>
                @if($job->status->isOpen())
                    <flux:input wire:model="statusNote" :placeholder="__('Optional note for the next status change')" size="sm" class="mt-3" />
                @endif
            </x-panel>

            <x-panel :title="__('Files')" :subtitle="__('Scans and uploads attached to this job')" icon="paper-clip">
                <livewire:documents.manager :model="$job" :key="'docs-job-'.$job->id" />
            </x-panel>
        </div>

        <div class="space-y-4">
            <x-panel :title="__('Billing')" icon="currency-rupee">
                @if($job->invoice)
                    <dl class="space-y-1 text-sm">
                        <div class="flex justify-between"><dt class="text-zinc-500">{{ __('Invoice') }}</dt><dd><a href="{{ route('invoices.show', $job->invoice) }}" class="font-medium hover:underline" wire:navigate>{{ $job->invoice->invoice_number }}</a></dd></div>
                        <div class="flex justify-between"><dt class="text-zinc-500">{{ __('Total') }}</dt><dd class="kdh-money">{{ money($job->invoice->total) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-zinc-500">{{ __('Paid (advance)') }}</dt><dd class="kdh-money text-leaf">{{ money($job->invoice->paid_amount) }}</dd></div>
                        <div class="flex justify-between font-semibold"><dt>{{ __('Balance') }}</dt><dd class="kdh-money {{ bccomp($job->invoice->balance_due, '0', 2) > 0 ? 'text-amber-600' : '' }}">{{ money($job->invoice->balance_due) }}</dd></div>
                    </dl>
                    <div class="mt-3"><flux:badge :color="$job->invoice->status->color()">{{ $job->invoice->status->label() }}</flux:badge></div>
                    @can('billing')
                        @if(bccomp($job->invoice->balance_due, '0', 2) > 0 && !$job->invoice->isCancelled())
                            <flux:modal.trigger name="job-payment"><flux:button class="mt-3 w-full" variant="primary" icon="currency-rupee" size="sm">{{ __('Record payment') }}</flux:button></flux:modal.trigger>
                        @endif
                    @endcan
                @else
                    <flux:text class="text-sm">{{ __('Not billed yet. Billing creates an invoice for :amt so advances and the balance can be tracked.', ['amt' => money($job->total_amount)]) }}</flux:text>
                    @can('billing')
                        @if($job->status !== \App\Enums\JobStatus::Cancelled)
                            <flux:button wire:click="bill" class="mt-3 w-full" variant="primary" icon="document-text" size="sm" wire:confirm="{{ __('Create invoice for this job?') }}">{{ __('Bill this job') }}</flux:button>
                        @endif
                    @endcan
                @endif
            </x-panel>

            <x-panel :title="__('Pickup checklist')" icon="clipboard-document-check">
                <ul class="space-y-2 text-sm">
                    <li class="flex items-center gap-2">@if($job->status === \App\Enums\JobStatus::Completed || $job->status === \App\Enums\JobStatus::Delivered)<flux:icon.check-circle class="size-4 text-leaf" />@else<flux:icon.minus-circle class="size-4 text-zinc-300" />@endif {{ __('Work completed') }}</li>
                    <li class="flex items-center gap-2">@if($job->invoice && bccomp($job->invoice->balance_due, '0', 2) <= 0 && ! $job->invoice->isCancelled())<flux:icon.check-circle class="size-4 text-leaf" />@else<flux:icon.minus-circle class="size-4 text-zinc-300" />@endif {{ __('Payment settled') }}</li>
                    <li class="flex items-center gap-2">@if($job->checklist && ! $unreturned)<flux:icon.check-circle class="size-4 text-leaf" />@elseif(! $job->checklist)<flux:icon.minus-circle class="size-4 text-zinc-300" />@else<flux:icon.exclamation-circle class="size-4 text-amber-500" />@endif {{ __('Documents returned') }}</li>
                </ul>
            </x-panel>
        </div>
    </div>

    <flux:modal name="job-payment" class="w-full max-w-md">
        <form wire:submit="recordPayment" class="space-y-4">
            <flux:heading size="lg">{{ __('Record payment / advance') }}</flux:heading>
            <flux:input wire:model="payAmount" type="number" step="0.01" min="0.01" :label="__('Amount (₹)')" required autofocus />
            <flux:select wire:model="payMethodId" :label="__('Method')">@foreach($methods as $m)<flux:select.option :value="$m->id">{{ $m->name }}</flux:select.option>@endforeach</flux:select>
            <flux:input wire:model="payReference" :label="__('Reference (optional)')" />
            <div class="flex justify-end gap-2"><flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close><flux:button type="submit" variant="primary">{{ __('Confirm') }}</flux:button></div>
        </form>
    </flux:modal>

    <flux:modal name="cancel-job" class="w-full max-w-md">
        <form wire:submit="setStatus('cancelled')" class="space-y-4">
            <flux:heading size="lg">{{ __('Cancel job :n', ['n' => $job->job_number]) }}</flux:heading>
            <flux:textarea wire:model="cancelNote" :label="__('Reason')" rows="2" required autofocus />
            @if($job->invoice && !$job->invoice->isCancelled())<flux:text class="text-sm text-amber-700">{{ __('The linked invoice :n stays as is. Cancel or settle it separately.', ['n' => $job->invoice->invoice_number]) }}</flux:text>@endif
            <div class="flex justify-end gap-2"><flux:modal.close><flux:button variant="ghost">{{ __('Keep job') }}</flux:button></flux:modal.close><flux:button type="submit" variant="danger">{{ __('Cancel job') }}</flux:button></div>
        </form>
    </flux:modal>
</div>

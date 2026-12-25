<div wire:poll.15s>
    <x-page-header :title="__('Scan & Print')" :subtitle="__('Customers upload and pay from their phone; you print and hand it over against the order number.')">
        <flux:button :href="route('scan-print.qr')" size="sm" icon="qr-code" target="_blank">{{ __('Shop QR & rates') }}</flux:button>
        <flux:button :href="route('scan-print.customer')" size="sm" variant="ghost" icon="arrow-top-right-on-square" target="_blank" rel="noopener">{{ __('Customer page') }}</flux:button>
        @can('settings')
            <flux:button :href="route('config.scan-print')" size="sm" variant="ghost" icon="cog-6-tooth" wire:navigate>{{ __('Settings') }}</flux:button>
        @endcan
    </x-page-header>

    @unless($enabled)
        <flux:callout variant="warning" icon="pause-circle" class="mb-4">
            <flux:callout.heading>{{ __('Customer uploads are switched off') }}</flux:callout.heading>
            <flux:callout.text>{{ __('The public upload page shows “not available”. Existing orders can still be processed here.') }} @can('settings')<a href="{{ route('config.scan-print') }}" wire:navigate class="underline">{{ __('Turn it on in Settings') }}</a>@endcan</flux:callout.text>
        </flux:callout>
    @endunless
    @if($rates['bw'] === null && $rates['colour'] === null)
        <flux:callout variant="danger" icon="exclamation-triangle" class="mb-4">
            <flux:callout.text>{{ __('No per-page printing rate is configured, so customers cannot order. Set a price on “Black & white printing” / “Colour printing” (unit: page) in Services & prices.') }}</flux:callout.text>
        </flux:callout>
    @endif

    @if($devices->isNotEmpty())
        <div class="mb-4 flex flex-wrap items-center gap-x-3 gap-y-1 rounded-xl border border-zinc-200 bg-white px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-800">
            <span class="inline-flex items-center gap-1.5 font-semibold"><flux:icon.printer class="size-4" /> {{ __('Shop printer') }}</span>
            @foreach($devices as $device)
                <span class="inline-flex flex-wrap items-center gap-1.5" wire:key="device-strip-{{ $device->id }}">
                    <span class="size-2 rounded-full {{ $device->isOnline() ? 'bg-leaf' : 'bg-red-500' }}" aria-hidden="true"></span>
                    <span>{{ $device->name }} · {{ $device->isOnline() ? __('online') : __('offline') }}</span>
                    <span class="text-zinc-500">· {{ $device->readyModes() === [] ? __('no tested printer') : implode(' + ', array_map(fn ($m) => $m === 'bw' ? __('B&W') : __('Colour'), $device->readyModes())) }}</span>
                    <flux:badge size="sm" color="{{ $device->automatic_enabled ? 'green' : 'amber' }}">{{ $device->automatic_enabled ? __('Automatic ON') : __('Automatic OFF') }}</flux:badge>
                </span>
            @endforeach
            <span class="ms-auto text-zinc-500">{{ $automatic ? __('Paid uploads print by themselves; you only hand them over.') : __('Orders are printed manually until automatic printing is switched on.') }}</span>
            @can('settings')<a href="{{ route('config.scan-print') }}" wire:navigate class="underline">{{ __('Settings') }}</a>@endcan
        </div>
    @endif

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <div class="inline-flex rounded-lg border border-zinc-200 bg-white p-0.5 dark:border-zinc-700 dark:bg-zinc-800">
            @foreach(['active' => __('Waiting'), 'to_print' => __('Paid · to print'), 'done' => __('Printed'), 'all' => __('All')] as $key => $label)
                <button type="button" wire:click="setTab('{{ $key }}')" class="flex items-center gap-1.5 rounded-md px-3 py-1.5 text-xs font-semibold {{ $tab === $key ? 'bg-ink text-white dark:bg-gold-300 dark:text-ink' : 'text-zinc-500 hover:text-zinc-900 dark:hover:text-white' }}">
                    {{ $label }}
                    @if(isset($counts[$key]) && $counts[$key] > 0)<span class="rounded-full px-1.5 text-[10px] {{ $tab === $key ? 'bg-white/20' : 'bg-zinc-100 dark:bg-zinc-700' }}">{{ $counts[$key] }}</span>@endif
                </button>
            @endforeach
        </div>
        <div class="w-full sm:w-72">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Order no., pickup name, reference')" size="sm" clearable />
        </div>
        <span class="ms-auto text-[11px] text-zinc-400" wire:loading.remove>{{ __('Auto-refreshes every 15 s') }}</span>
        <span class="ms-auto text-[11px] text-zinc-400" wire:loading>{{ __('Refreshing…') }}</span>
    </div>

    @if($orders->isEmpty())
        <x-empty-state icon="printer" :title="$tab === 'active' ? __('No uploads waiting') : __('Nothing here')" :description="__('When a customer scans the shop QR and uploads a file, it appears here within seconds.')">
            <flux:button :href="route('scan-print.qr')" size="sm" icon="qr-code" target="_blank">{{ __('Print the shop QR poster') }}</flux:button>
        </x-empty-state>
    @else
        <div class="grid gap-3">
            @foreach($orders as $order)
                @php($pages = $order->last_page - $order->first_page + 1)
                @php($amount = money(number_format($order->amount_paise / 100, 2, '.', '')))
                @php($mine = $order->print_status === 'printing' && $order->printing_by === auth()->id())
                @php($stage = ! $order->available() && in_array($order->print_status, ['queued', 'failed', 'printing'], true) ? 'expired' : ($order->print_status === 'completed' ? 'done' : ($order->print_status === 'cancelled' ? 'cancelled' : ($order->payment_status === 'pending' ? 'collect' : ($order->print_status === 'printing' ? 'printing' : 'print')))))
                <article id="order-{{ $order->id }}" wire:key="order-{{ $order->id }}" class="kdh-card p-4 {{ $stage === 'print' ? 'border-sky-300 dark:border-sky-800' : '' }} {{ $stage === 'printing' && $mine ? 'border-gold-400' : '' }}">
                    <div class="flex flex-wrap items-start gap-4">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-display text-lg font-extrabold">#{{ $order->id }}</span>
                                @if($order->available() && $order->pickup_name)<span class="font-semibold">{{ $order->pickup_name }}</span>@endif
                                @switch($stage)
                                    @case('collect')<flux:badge size="sm" color="amber">{{ $order->payment_method === 'online' ? __('Awaiting online payment') : __('Collect :amount :method', ['amount' => $amount, 'method' => strtoupper($order->payment_method)]) }}</flux:badge>@break
                                    @case('print')<flux:badge size="sm" color="sky">{{ $order->print_status === 'failed' ? __('Paid · retry print') : __('Paid · print now') }}</flux:badge>@break
                                    @case('printing')<flux:badge size="sm" color="blue">{{ $mine ? __('You are printing') : ($order->printing_by === null ? __('Printing automatically') : __('Printing (other operator)')) }}</flux:badge>@break
                                    @case('done')<flux:badge size="sm" color="green">{{ __('Printed') }}</flux:badge>@break
                                    @case('cancelled')<flux:badge size="sm" color="zinc">{{ $order->payment_status === 'refunded' ? __('Refunded · cancelled') : __('Cancelled') }}</flux:badge>@break
                                    @default<flux:badge size="sm" color="zinc">{{ __('Expired') }}</flux:badge>
                                @endswitch
                            </div>
                            <div class="mt-1 text-sm text-zinc-600 dark:text-zinc-300">
                                @if($order->colour === 'mixed')
                                    <span class="font-semibold">{{ trans_choice(':n document|:n documents', $order->parts->count(), ['n' => $order->parts->count()]) }}</span> · {{ $order->parts->sum(fn ($part) => $part->pages * $part->copies) }} {{ __('sheets') }} · A4 · {{ __('printed in order') }}
                                @else
                                    <span class="font-semibold">{{ $pages }} {{ $pages === 1 ? __('page') : __('pages') }}</span> × {{ $order->copies }} {{ $order->copies === 1 ? __('copy') : __('copies') }} · {{ $order->colour === 'bw' ? __('Black & white') : __('Colour') }} · A4
                                    @if($order->pages > 1) · {{ __('pages :a–:b of :n', ['a' => $order->first_page, 'b' => $order->last_page, 'n' => $order->pages]) }}@endif
                                @endif
                            </div>
                            <div class="mt-1 flex flex-wrap gap-x-3 text-xs text-zinc-500">
                                <span>{{ $order->created_at->format('d M, h:i A') }}</span>
                                @if($order->available() && $order->guest_reference)<span>{{ __('Guest') }} {{ $order->guest_reference }}</span>@endif
                                @if($order->invoice)<a href="{{ route('invoices.show', $order->invoice) }}" wire:navigate class="underline">{{ $order->invoice->invoice_number }}</a>@endif
                                @if($order->payment_method === 'online' && $order->payment_status !== 'pending')<span class="font-semibold text-leaf">{{ __('Paid online') }}</span>@endif
                                @if($order->payment_reference)<span>{{ __('Ref') }} {{ $order->payment_reference }}</span>@endif
                                @if($order->refund_reference)<span>{{ __('Refund') }} {{ $order->refund_reference }}</span>@endif
                                @if($order->print_attempts > 1)<span>{{ __('Attempts: :n', ['n' => $order->print_attempts]) }}</span>@endif
                                @if($order->available())<span>{{ __('File expires :t', ['t' => $order->expires_at->diffForHumans()]) }}</span>@endif
                            </div>
                        </div>
                        <div class="kdh-display kdh-money text-2xl">{{ $amount }}</div>
                    </div>

                    <div class="mt-3 flex flex-wrap items-center gap-2 border-t border-zinc-100 pt-3 dark:border-zinc-700">
                        @if($order->available())
                            <flux:button wire:click="preview({{ $order->id }})" size="sm" variant="ghost" icon="eye">{{ __('Preview') }}</flux:button>
                        @endif

                        @if($stage === 'collect' && $order->payment_method === 'online')
                            <span class="text-xs text-zinc-500">{{ __('Customer pays on their phone; this card updates itself.') }}</span>
                            <flux:button wire:click="check({{ $order->id }})" size="sm" variant="ghost" icon="arrow-path">{{ __('Check payment') }}</flux:button>
                            <flux:button wire:click="act({{ $order->id }}, 'cancel')" size="sm" variant="ghost" class="text-red-600" wire:confirm="{{ __('Cancel unpaid order #:id?', ['id' => $order->id]) }}">{{ __('Cancel') }}</flux:button>
                        @elseif($stage === 'collect')
                            @can('billing')
                                <flux:button wire:click="startPay({{ $order->id }})" size="sm" variant="primary" icon="banknotes" wire:confirm="{{ $order->payment_method === 'cash' ? __('Confirm :amount received in cash? This creates a paid bill.', ['amount' => $amount]) : null }}">{{ __('Received :amount', ['amount' => $amount]) }}</flux:button>
                            @else
                                <span class="text-xs text-zinc-500">{{ __('Ask a billing user to confirm the payment.') }}</span>
                            @endcan
                            <flux:button wire:click="act({{ $order->id }}, 'cancel')" size="sm" variant="ghost" class="text-red-600" wire:confirm="{{ __('Cancel unpaid order #:id?', ['id' => $order->id]) }}">{{ __('Cancel') }}</flux:button>
                        @endif

                        @if($order->colour === 'mixed' && in_array($stage, ['print', 'printing'], true))
                            @php($next = $order->parts->first(fn ($part) => $part->print_status !== 'completed'))
                            <ol class="w-full space-y-1.5">
                                @foreach($order->parts as $part)
                                    @php($partMine = $part->print_status === 'printing' && $part->printing_by === auth()->id())
                                    <li class="flex flex-wrap items-center gap-2 rounded-lg border px-3 py-2 text-sm {{ $part->print_status === 'completed' ? 'border-zinc-100 text-zinc-400 dark:border-zinc-700' : ($next?->id === $part->id ? 'border-sky-300 dark:border-sky-800' : 'border-zinc-200 dark:border-zinc-700') }}">
                                        <span class="font-semibold">{{ __('Doc :n', ['n' => $part->position]) }}</span>
                                        <span>{{ $part->pages }} × {{ $part->copies }} · {{ $part->colour === 'bw' ? __('B&W') : __('Colour') }} · {{ $part->orientation }}</span>
                                        @php($attempt = $part->activeAttempt)
                                        @php($lastAuto = $part->print_status === 'failed' && $part->latestAttempt?->state === \App\Models\PrintAttempt::FAILED ? $part->latestAttempt : null)
                                        @if($part->print_status === 'completed')<flux:badge size="sm" color="green">{{ __('Printed') }}</flux:badge>@endif
                                        @if($attempt)
                                            <flux:badge size="sm" color="{{ $attempt->state === \App\Models\PrintAttempt::AMBIGUOUS ? 'red' : 'blue' }}">{{ $attempt->label() }}</flux:badge>
                                            @if($attempt->reasonLabel())<span class="text-xs text-red-600">{{ $attempt->reasonLabel() }}</span>@endif
                                            @if($attempt->spooler_job_id)<span class="text-xs text-zinc-500">{{ __('Windows job :n', ['n' => $attempt->spooler_job_id]) }}</span>@endif
                                        @elseif($lastAuto)
                                            <flux:badge size="sm" color="red">{{ __('Automatic print failed') }}</flux:badge>
                                            <span class="text-xs text-red-600">{{ $lastAuto->reasonLabel() }}</span>
                                        @elseif($part->print_status === 'failed')<flux:badge size="sm" color="red">{{ __('Failed') }}</flux:badge>@endif
                                        <span class="ms-auto flex flex-wrap items-center gap-1.5">
                                            @if($order->available() && $part->path !== null)
                                                <flux:button wire:click="preview({{ $order->id }}, {{ $part->id }})" size="xs" variant="ghost" icon="eye" />
                                            @endif
                                            @if($attempt && (in_array($attempt->state, [\App\Models\PrintAttempt::AMBIGUOUS, \App\Models\PrintAttempt::SPOOL_SUBMITTED], true) || ($attempt->state === \App\Models\PrintAttempt::AUTHORIZED && $attempt->start_before?->isPast())))
                                                <span class="text-xs text-zinc-500">{{ __('Look at the printer:') }}</span>
                                                <flux:button wire:click="resolveAttempt('{{ $attempt->id }}', 'completed')" size="xs" variant="primary" icon="check" class="!bg-leaf" wire:confirm="{{ __('Confirm the pages for document :n came out of the printer correctly?', ['n' => $part->position]) }}">{{ __('It printed') }}</flux:button>
                                                <flux:button wire:click="resolveAttempt('{{ $attempt->id }}', 'retry')" size="xs" variant="ghost" icon="arrow-path" wire:confirm="{{ __('Nothing (usable) came out? The shop printer will print document :n again. Check paper and the Windows print queue first.', ['n' => $part->position]) }}">{{ __('Print again') }}</flux:button>
                                            @elseif($attempt)
                                                <span class="text-xs text-zinc-500">{{ __('Automatic · :t', ['t' => $attempt->updated_at->diffForHumans()]) }}</span>
                                            @elseif($next?->id === $part->id && in_array($part->print_status, ['queued', 'failed'], true))
                                                @if($lastAuto && $automatic)
                                                    <flux:button wire:click="requeue({{ $part->id }})" size="xs" variant="primary" icon="arrow-path">{{ __('Send to printer again') }}</flux:button>
                                                @endif
                                                @if($automatic && $part->print_status === 'queued' && $part->automatable())
                                                    <span class="text-xs text-zinc-500">{{ __('Waiting for the shop printer…') }}</span>
                                                    <flux:button wire:click="act({{ $order->id }}, 'start', {{ $part->id }})" size="xs" variant="ghost" icon="printer">{{ __('Print manually') }}</flux:button>
                                                @else
                                                    <flux:button wire:click="act({{ $order->id }}, 'start', {{ $part->id }})" size="xs" variant="primary" icon="printer">{{ $part->print_status === 'failed' ? ($lastAuto ? __('Print manually') : __('Retry')) : __('Print now') }}</flux:button>
                                                @endif
                                            @elseif($partMine)
                                                <flux:button :href="route('scan-print.document', ['order' => $order, 'part' => $part->id, 'print' => 1])" size="xs" variant="primary" icon="arrow-down-tray">{{ __('Open print file') }}</flux:button>
                                                <flux:button wire:click="act({{ $order->id }}, 'complete', {{ $part->id }})" size="xs" variant="primary" icon="check" class="!bg-leaf">{{ __('Printed OK') }}</flux:button>
                                                <flux:button wire:click="act({{ $order->id }}, 'fail', {{ $part->id }})" size="xs" variant="ghost">{{ __('Failed') }}</flux:button>
                                            @elseif($part->print_status === 'printing')
                                                <span class="text-xs text-zinc-500">{{ __('Other operator') }}</span>
                                            @endif
                                        </span>
                                    </li>
                                @endforeach
                            </ol>
                        @endif

                        @if($order->colour !== 'mixed' && $stage === 'print')
                            <flux:button wire:click="act({{ $order->id }}, 'start')" size="sm" variant="primary" icon="printer">{{ $order->print_status === 'failed' ? __('Retry print') : __('Print now') }}</flux:button>
                        @endif

                        @if($order->colour !== 'mixed' && $stage === 'printing' && $mine)
                            <flux:button :href="route('scan-print.document', ['order' => $order, 'print' => 1])" size="sm" variant="primary" icon="arrow-down-tray">{{ __('Open print file') }}</flux:button>
                            <span class="text-xs text-zinc-500">{{ __('A4 · single-sided · pages :a–:b · :c copies · :colour', ['a' => $order->first_page, 'b' => $order->last_page, 'c' => $order->copies, 'colour' => $order->colour === 'bw' ? __('B&W') : __('colour')]) }}</span>
                            <span class="ms-auto flex gap-2">
                                <flux:button wire:click="act({{ $order->id }}, 'complete')" size="sm" variant="primary" icon="check" class="!bg-leaf">{{ __('Printed OK') }}</flux:button>
                                <flux:button wire:click="act({{ $order->id }}, 'fail')" size="sm" variant="ghost">{{ __('Failed') }}</flux:button>
                            </span>
                        @endif

                        @if($stage === 'done')
                            <span class="text-xs text-zinc-500">{{ __('Hand over against order #:id', ['id' => $order->id]) }}{{ $order->pickup_name ? ' · '.$order->pickup_name : '' }}</span>
                        @endif

                        @if($order->payment_method === 'online' && $order->payment_status === 'paid' && in_array($order->print_status, ['queued', 'failed'], true))
                            @can('billing')
                                <flux:button wire:click="startRefund({{ $order->id }})" size="sm" variant="ghost" class="ms-auto text-red-600" icon="arrow-uturn-left">{{ __('Refund') }}</flux:button>
                            @endcan
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
        <div class="mt-4">{{ $orders->links() }}</div>
    @endif

    <flux:modal name="scan-print-refund" class="w-full max-w-md">
        <form wire:submit="confirmRefund" class="space-y-4">
            <flux:heading size="lg">{{ __('Refund online payment') }}</flux:heading>
            <flux:text>{{ __('The full amount goes back to the customer through Razorpay (usually 5–7 working days). The KDH receipt is reversed and the bill cancelled with your reason. The order cannot be printed afterwards.') }}</flux:text>
            <flux:textarea wire:model="refundReason" :label="__('Reason')" rows="2" required :placeholder="__('e.g. Printer out of toner, customer could not wait')" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Keep') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="danger">{{ __('Refund now') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="scan-print-pay" class="w-full max-w-md">
        <form wire:submit="confirmPay" class="space-y-4">
            <flux:heading size="lg">{{ __('Confirm UPI payment') }}</flux:heading>
            <flux:text>{{ __('Check the money actually arrived in the shop UPI app or bank before confirming. Enter the transaction reference from the app, not from a customer screenshot.') }}</flux:text>
            <flux:input wire:model="reference" :label="__('UPI transaction reference')" required autofocus autocomplete="off" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Confirm received') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="scan-print-preview" class="w-full max-w-3xl">
        @if($preview)
            <div class="space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <flux:heading size="lg">{{ __('Order #:id · page :p', ['id' => $preview->id, 'p' => $previewPage]) }}{{ $previewPartId ? ' · '.__('Doc :n', ['n' => $preview->parts->firstWhere('id', $previewPartId)?->position]) : '' }}</flux:heading>
                    @if($previewRange[1] > $previewRange[0])
                        <div class="flex items-center gap-1">
                            <flux:button wire:click="previewStep(-1)" size="xs" icon="chevron-left" :disabled="$previewPage <= $previewRange[0]" />
                            <span class="kdh-money text-xs text-zinc-500">{{ $previewPage }} / {{ $previewRange[1] }}</span>
                            <flux:button wire:click="previewStep(1)" size="xs" icon="chevron-right" :disabled="$previewPage >= $previewRange[1]" />
                        </div>
                    @endif
                </div>
                <div class="grid min-h-64 place-items-center rounded-xl bg-zinc-100 p-2 dark:bg-zinc-900">
                    <img src="{{ route('scan-print.document', array_filter(['order' => $preview, 'page' => $previewPage, 'part' => $previewPartId])) }}" alt="{{ __('Document page preview') }}" class="max-h-[70vh] max-w-full rounded object-contain" wire:key="preview-{{ $preview->id }}-{{ $previewPartId }}-{{ $previewPage }}" />
                </div>
                <p class="text-xs text-zinc-500">{{ __('Preview only. Printing needs a paid order and the “Print now” claim.') }}</p>
            </div>
        @else
            <flux:text>{{ __('Preview unavailable. The file may have expired.') }}</flux:text>
        @endif
    </flux:modal>
</div>

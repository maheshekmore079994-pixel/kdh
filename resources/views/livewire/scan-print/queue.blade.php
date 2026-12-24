<div wire:poll.15s>
    <x-page-header :title="__('Scan & Print')" :subtitle="__('Customers upload from their phone; you confirm the money, print, and hand it over against the order number.')">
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
                                    @case('collect')<flux:badge size="sm" color="amber">{{ __('Collect :amount :method', ['amount' => $amount, 'method' => strtoupper($order->payment_method)]) }}</flux:badge>@break
                                    @case('print')<flux:badge size="sm" color="sky">{{ $order->print_status === 'failed' ? __('Paid · retry print') : __('Paid · print now') }}</flux:badge>@break
                                    @case('printing')<flux:badge size="sm" color="blue">{{ $mine ? __('You are printing') : __('Printing (other operator)') }}</flux:badge>@break
                                    @case('done')<flux:badge size="sm" color="green">{{ __('Printed') }}</flux:badge>@break
                                    @case('cancelled')<flux:badge size="sm" color="zinc">{{ __('Cancelled') }}</flux:badge>@break
                                    @default<flux:badge size="sm" color="zinc">{{ __('Expired') }}</flux:badge>
                                @endswitch
                            </div>
                            <div class="mt-1 text-sm text-zinc-600 dark:text-zinc-300">
                                <span class="font-semibold">{{ $pages }} {{ $pages === 1 ? __('page') : __('pages') }}</span> × {{ $order->copies }} {{ $order->copies === 1 ? __('copy') : __('copies') }} · {{ $order->colour === 'bw' ? __('Black & white') : __('Colour') }} · A4
                                @if($order->pages > 1) · {{ __('pages :a–:b of :n', ['a' => $order->first_page, 'b' => $order->last_page, 'n' => $order->pages]) }}@endif
                            </div>
                            <div class="mt-1 flex flex-wrap gap-x-3 text-xs text-zinc-500">
                                <span>{{ $order->created_at->format('d M, h:i A') }}</span>
                                @if($order->available() && $order->guest_reference)<span>{{ __('Guest') }} {{ $order->guest_reference }}</span>@endif
                                @if($order->invoice)<a href="{{ route('invoices.show', $order->invoice) }}" wire:navigate class="underline">{{ $order->invoice->invoice_number }}</a>@endif
                                @if($order->payment_reference)<span>{{ __('Ref') }} {{ $order->payment_reference }}</span>@endif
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

                        @if($stage === 'collect')
                            @can('billing')
                                <flux:button wire:click="startPay({{ $order->id }})" size="sm" variant="primary" icon="banknotes" wire:confirm="{{ $order->payment_method === 'cash' ? __('Confirm :amount received in cash? This creates a paid bill.', ['amount' => $amount]) : null }}">{{ __('Received :amount', ['amount' => $amount]) }}</flux:button>
                            @else
                                <span class="text-xs text-zinc-500">{{ __('Ask a billing user to confirm the payment.') }}</span>
                            @endcan
                            <flux:button wire:click="act({{ $order->id }}, 'cancel')" size="sm" variant="ghost" class="text-red-600" wire:confirm="{{ __('Cancel unpaid order #:id?', ['id' => $order->id]) }}">{{ __('Cancel') }}</flux:button>
                        @endif

                        @if($stage === 'print')
                            <flux:button wire:click="act({{ $order->id }}, 'start')" size="sm" variant="primary" icon="printer">{{ $order->print_status === 'failed' ? __('Retry print') : __('Print now') }}</flux:button>
                        @endif

                        @if($stage === 'printing' && $mine)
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
                    </div>
                </article>
            @endforeach
        </div>
        <div class="mt-4">{{ $orders->links() }}</div>
    @endif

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
                    <flux:heading size="lg">{{ __('Order #:id · page :p', ['id' => $preview->id, 'p' => $previewPage]) }}</flux:heading>
                    @if($preview->last_page > $preview->first_page)
                        <div class="flex items-center gap-1">
                            <flux:button wire:click="previewStep(-1)" size="xs" icon="chevron-left" :disabled="$previewPage <= $preview->first_page" />
                            <span class="kdh-money text-xs text-zinc-500">{{ $previewPage }} / {{ $preview->last_page }}</span>
                            <flux:button wire:click="previewStep(1)" size="xs" icon="chevron-right" :disabled="$previewPage >= $preview->last_page" />
                        </div>
                    @endif
                </div>
                <div class="grid min-h-64 place-items-center rounded-xl bg-zinc-100 p-2 dark:bg-zinc-900">
                    <img src="{{ route('scan-print.document', ['order' => $preview, 'page' => $previewPage]) }}" alt="{{ __('Document page preview') }}" class="max-h-[70vh] max-w-full rounded object-contain" wire:key="preview-{{ $preview->id }}-{{ $previewPage }}" />
                </div>
                <p class="text-xs text-zinc-500">{{ __('Preview only. Printing needs a paid order and the “Print now” claim.') }}</p>
            </div>
        @else
            <flux:text>{{ __('Preview unavailable. The file may have expired.') }}</flux:text>
        @endif
    </flux:modal>
</div>

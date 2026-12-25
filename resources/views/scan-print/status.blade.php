@php
    $active = $order->available() && ! in_array($order->print_status, ['completed', 'cancelled'], true);
    $pages = $order->last_page - $order->first_page + 1;
    $amount = '₹'.number_format($order->amount_paise / 100, 2);
    $step = ! $order->available() ? 'expired' : match (true) {
        $order->print_status === 'cancelled' => 'cancelled',
        $order->print_status === 'completed' => 'ready',
        $order->payment_status !== 'paid' => 'pay',
        default => 'printing',
    };
@endphp
<x-scan-print.layout :title="__('Print order #:id', ['id' => $order->id])" :business="$business">
    <x-slot:head>@if ($active && ! $checkout)<meta http-equiv="refresh" content="15">@endif@if ($checkout)<script src="https://checkout.razorpay.com/v1/checkout.js"></script>@endif</x-slot:head>

    <h1 class="sr-only">{{ __('Print order #:id', ['id' => $order->id]) }}</h1>
    <div class="rounded-3xl bg-white p-5 text-center shadow-sm">
        <p class="kdh-eyebrow">{{ __('Show this at the counter') }}</p>
        <p class="font-display text-6xl font-extrabold tracking-tight">#{{ $order->id }}</p>
        @if ($order->available() && $order->pickup_name)<p class="mt-1 text-lg font-semibold">{{ $order->pickup_name }}</p>@endif
        <p class="mt-3 text-sm text-zinc-600">@if($order->colour === 'mixed'){{ trans_choice(':n document|:n documents', $order->parts->count(), ['n' => $order->parts->count()]) }} · {{ $order->parts->sum(fn ($part) => $part->pages * $part->copies) }} {{ __('printed sheets') }}@else{{ $pages }} {{ $pages === 1 ? __('page') : __('pages') }} × {{ $order->copies }} {{ $order->copies === 1 ? __('copy') : __('copies') }} · {{ $order->colour === 'bw' ? __('Black & white') : __('Colour') }}@endif</p>
        @if($order->colour === 'mixed')
            <ul class="mt-2 space-y-0.5 text-left text-xs text-zinc-600">
                @foreach($order->parts as $part)<li class="flex justify-between gap-2"><span>{{ __('Document :n', ['n' => $part->position]) }} · {{ $part->pages }} × {{ $part->copies }} · {{ $part->colour === 'bw' ? __('B&W') : __('Colour') }}</span><span>{{ $part->print_status === 'completed' ? __('Printed') : ($part->print_status === 'printing' ? __('Printing…') : '') }}</span></li>@endforeach
            </ul>
        @endif
        <p class="mt-1 font-display text-3xl font-extrabold">{{ $amount }}</p>
        @if ($order->available() && $order->guest_reference)<p class="mt-2 text-xs text-zinc-400">{{ __('Guest reference') }} <span data-guest-reference>{{ $order->guest_reference }}</span></p>@endif
    </div>

    <ol class="mt-5 space-y-2">
        @foreach ([
            'pay' => [__('Pay :amount', ['amount' => $amount]), $order->payment_status === 'paid' ? __('Received, thank you.') : ($order->payment_status === 'refunded' ? __('Refunded to your payment method.') : match ($order->payment_method) { 'online' => __('Pay securely online below.'), 'upi' => __('Pay by UPI below or at the counter.'), default => __('Pay cash at the counter.') })],
            'printing' => [__('We print it'), $order->print_status === 'completed' ? __('Done.') : ($order->print_status === 'printing' ? __('Printing now…') : __('Starts as soon as payment is confirmed.'))],
            'ready' => [__('Collect'), $order->print_status === 'completed' ? __('Ready! Show your order number.') : __('We call your name or order number.')],
        ] as $key => [$label, $hint])
            @php($done = ($key === 'pay' && $order->payment_status === 'paid') || ($key === 'printing' && $order->print_status === 'completed') || ($key === 'ready' && $order->print_status === 'completed'))
            @php($current = $step === $key)
            <li class="flex items-start gap-3 rounded-2xl p-3 {{ $current ? 'bg-ink text-white' : 'bg-white' }}">
                <span class="grid size-7 shrink-0 place-items-center rounded-full text-xs font-bold {{ $done ? 'bg-leaf text-white' : ($current ? 'bg-gold-400 text-ink' : 'bg-zinc-100 text-zinc-500') }}">{{ $done ? '✓' : $loop->iteration }}</span>
                <span class="min-w-0"><span class="block font-semibold">{{ $label }}</span><span class="block text-sm {{ $current ? 'text-white/70' : 'text-zinc-500' }}">{{ $hint }}</span></span>
            </li>
        @endforeach
    </ol>

    @if (session('scan-print-notice'))<p role="status" class="mt-4 rounded-2xl border border-gold-200 bg-gold-50 p-3 text-center text-sm">{{ session('scan-print-notice') }}</p>@endif

    @if ($step === 'pay' && $order->payment_method === 'online')
        @if ($checkout)
            <div x-data="kdhCheckout(@js($checkout))" class="mt-4">
                <button type="button" x-on:click="pay()" x-bind:disabled="busy" data-pay-online class="block w-full rounded-2xl bg-gold-400 px-4 py-4 text-center font-display text-lg font-extrabold text-ink disabled:opacity-60">{{ __('Pay :amount securely', ['amount' => $amount]) }}</button>
                <p class="mt-2 text-center text-xs text-zinc-500">{{ __('UPI, cards, net banking and wallets via Razorpay. We never see your card or UPI PIN.') }}</p>
                @if ($checkout['test_mode'])<p class="mt-1 text-center text-xs font-semibold text-amber-700">{{ __('Test mode: no real money is charged.') }}</p>@endif
                <p x-show="message" x-text="message" role="status" class="mt-3 rounded-2xl bg-white p-3 text-center text-sm"></p>
            </div>
            <script>
                function kdhCheckout(options) {
                    return {
                        busy: false,
                        message: '',
                        pay() {
                            if (this.busy || typeof Razorpay === 'undefined') { this.message = @js(__('Payment window could not load. Check your connection and reload this page.')); return; }
                            this.busy = true; this.message = '';
                            const self = this;
                            const checkout = new Razorpay({
                                key: options.key, amount: options.amount, currency: 'INR', order_id: options.order_id,
                                name: options.name, description: options.description, prefill: { name: options.prefill_name },
                                theme: { color: '#d59a2f' }, retry: { enabled: true, max_count: 3 },
                                modal: { ondismiss() { self.busy = false; self.message = @js(__('Payment not completed. Tap Pay to try again.')); } },
                                handler(response) { self.verify(response); },
                            });
                            checkout.on('payment.failed', function () { self.busy = false; self.message = @js(__('Payment failed. Nothing was charged; tap Pay to try again.')); });
                            checkout.open();
                        },
                        async verify(response) {
                            this.message = @js(__('Confirming payment…'));
                            try {
                                const result = await fetch(options.verify_url, {
                                    method: 'POST', credentials: 'same-origin',
                                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) },
                                    body: JSON.stringify({ token: options.token, razorpay_payment_id: response.razorpay_payment_id, razorpay_order_id: response.razorpay_order_id, razorpay_signature: response.razorpay_signature }),
                                });
                                if (!result.ok) throw new Error('verify');
                                location.replace(options.verify_url.replace(/\/payment\/verify$/, '') + '/status/' + options.token);
                            } catch (e) {
                                this.busy = false;
                                this.message = @js(__('Payment made but not confirmed yet. Use “Check payment” below in a moment; do not pay again.'));
                            }
                        },
                    };
                }
            </script>
        @elseif ($checkoutError)
            <p role="alert" class="mt-4 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm">{{ __('Online payment is temporarily unavailable (:reason). Reload in a minute or ask at the counter.', ['reason' => $checkoutError]) }}</p>
        @endif
        @if ($order->gateway_order_id)
            <form method="POST" action="{{ route('scan-print.payment.check', $order->public_token) }}" class="mt-3 text-center">@csrf<button class="text-sm text-zinc-500 underline">{{ __('Paid already? Check payment') }}</button></form>
        @endif
    @endif

    @if ($step === 'expired')
        <p role="alert" class="mt-4 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm">{{ __('This file has expired and was deleted. If you already paid, please speak to the operator.') }}</p>
    @elseif ($step === 'cancelled')
        <p role="alert" class="mt-4 rounded-2xl bg-white p-4 text-sm">{{ __('This order was cancelled. You can start a new one below.') }}</p>
    @elseif ($step === 'pay' && $order->payment_method === 'upi' && $upiAvailable)
        @php($upi = 'upi://pay?'.http_build_query(['pa' => $upiId, 'pn' => ($business['name'] ?? '') ?: config('app.name'), 'am' => number_format($order->amount_paise / 100, 2, '.', ''), 'cu' => 'INR', 'tn' => 'KDH Print '.$order->id], '', '&', PHP_QUERY_RFC3986))
        <a href="{{ $upi }}" class="mt-4 block rounded-2xl bg-gold-400 px-4 py-4 text-center font-display text-lg font-extrabold text-ink">{{ __('Open UPI app · pay :amount', ['amount' => $amount]) }}</a>
        <p class="mt-2 text-center text-xs text-zinc-500">{{ __('Pay once to :upi. Show the transaction reference at the counter; the operator confirms after checking the money arrived.', ['upi' => $upiId]) }}</p>
    @elseif ($step === 'pay' && $order->payment_method !== 'online')
        <p class="mt-4 text-center text-sm text-zinc-600">{{ __('Pay at the counter. Do not pay again if you already have.') }}</p>
    @endif

    @if ($active)<p class="mt-4 text-center text-xs text-zinc-400">{{ __('This page updates on its own while your order is active. Keep it private.') }}</p>@endif

    <form method="POST" action="{{ route('scan-print.new') }}" class="mt-6 text-center">@csrf<button class="text-sm text-zinc-500 underline">{{ __('Print another file') }}</button></form>
</x-scan-print.layout>

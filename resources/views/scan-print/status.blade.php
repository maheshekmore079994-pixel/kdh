<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    @if ($order->available() && ! in_array($order->print_status, ['completed', 'cancelled'], true))<meta http-equiv="refresh" content="15">@endif
    <title>Print order · Khadavli Digital Hub</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-zinc-100 text-zinc-900">
<main class="mx-auto max-w-lg p-5 sm:p-8">
    <h1 class="text-3xl font-bold">Print order #{{ $order->id }}</h1>
    <div class="mt-5 grid gap-3 rounded-xl bg-white p-5 shadow-sm">
        <p class="text-sm text-zinc-600">Show this order number to the operator when collecting.</p>
        @if ($order->available() && $order->guest_reference)
            <p class="text-sm">Guest reference: <strong data-guest-reference>{{ $order->guest_reference }}</strong></p>
        @endif
        @if ($order->available() && $order->pickup_name)
            <p>Pickup name: {{ $order->pickup_name }}</p>
        @endif
        <p class="text-4xl font-bold">₹{{ number_format($order->amount_paise / 100, 2) }}</p>
        @if ($order->colour === 'mixed')
            <p>{{ $order->parts->sum(fn ($part) => $part->pages * $part->copies) }} printed sheets · {{ $order->parts->count() }} documents</p>
            <ul class="grid gap-1 text-sm">
                @foreach ($order->parts as $part)
                    <li>Document {{ $part->position }}: {{ $part->pages }} pages × {{ $part->copies }} copies · {{ $part->colour === 'bw' ? 'Black & white' : 'Colour' }} · {{ $order->dispatch_mode === 'agent' && $part->print_status === 'completed' ? 'Printer reported printed / resolved' : ucfirst($part->print_status) }}</li>
                @endforeach
            </ul>
        @else
        <p>{{ $order->last_page - $order->first_page + 1 }} pages × {{ $order->copies }} copies · {{ $order->colour === 'bw' ? 'Black & white' : 'Colour' }}</p>
        @endif
        <p>Payment: <strong>{{ ucfirst($order->payment_status) }}</strong></p>
        <p>Printing: <strong>{{ $order->dispatch_mode === 'agent' && $order->print_status === 'completed' ? 'Printer reported printed — collect at counter' : ucfirst($order->print_status) }}</strong></p>
        @if (! $order->available())
            <p>Document expired. Contact the operator if payment was made.</p>
        @elseif ($order->payment_status === 'pending' && $order->print_status === 'queued')
            @if ($order->payment_method === 'upi' && $upiAvailable)
                @php($upi = 'upi://pay?'.http_build_query(['pa' => config('scan-print.upi_id'), 'pn' => 'Khadavli Digital Hub', 'am' => number_format($order->amount_paise / 100, 2, '.', ''), 'cu' => 'INR', 'tn' => 'KDH Print '.$order->id], '', '&', PHP_QUERY_RFC3986))
                <a href="{{ $upi }}" class="rounded-lg bg-blue-700 p-3 text-center font-semibold text-white">Open UPI app</a>
                <p class="text-sm">Pay once to {{ config('scan-print.upi_id') }} and show your transaction reference at the shop. The operator checks the actual received payment before confirming.</p>
            @else
                <p>Pay the operator at the shop. Do not pay again if you have already paid.</p>
            @endif
        @endif
        <p class="text-xs text-zinc-600">This page refreshes while your order is active. Keep it private.</p>
    </div>
    <form method="POST" action="{{ route('scan-print.new') }}" class="mt-5">@csrf<button class="underline">Start another print order</button></form>
</main>
</body>
</html>

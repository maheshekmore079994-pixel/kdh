@php($businessName = ($business['name'] ?? '') ?: config('app.name'))
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Shop upload QR') }} · {{ $businessName }}</title>
    @vite(['resources/css/app.css'])
    <style>
        @page { size: A4 portrait; margin: 12mm; }
        @media print { .screen-only { display: none !important; } body { background: white !important; padding: 0 !important; } main { box-shadow: none !important; border: 0 !important; min-height: 265mm; } }
    </style>
</head>
<body class="min-h-screen bg-paper p-5 text-zinc-900">
    <nav class="screen-only mx-auto mb-4 flex max-w-xl flex-wrap items-center justify-between gap-3">
        <a class="text-sm underline" href="{{ route('scan-print.index') }}">← {{ __('Back to orders') }}</a>
        <button type="button" onclick="window.print()" class="rounded-xl bg-ink px-4 py-2 text-sm font-semibold text-white">{{ __('Print QR poster') }}</button>
    </nav>
    <main class="mx-auto flex max-w-xl flex-col items-center rounded-3xl border border-zinc-200 bg-white p-10 text-center shadow-sm">
        <img src="{{ asset('images/brand/kdh-master-emblem.webp') }}" class="h-28 w-28 object-contain" alt="">
        <p class="mt-3 font-display text-xl font-extrabold uppercase tracking-wide">{{ $businessName }}</p>
        <h1 class="mt-8 font-display text-5xl font-extrabold tracking-tight">{{ __('Scan & Print') }}</h1>
        <p class="mt-3 text-xl text-zinc-600">{{ __('Print from your phone. No app needed.') }}</p>
        <div class="my-8 rounded-2xl border-4 border-ink p-4">{!! $qr !!}</div>
        <ol class="grid w-full grid-cols-3 gap-3 text-sm font-semibold">
            <li class="rounded-xl bg-paper p-3"><span class="block font-display text-2xl text-gold-500">1</span>{{ __('Scan with camera') }}</li>
            <li class="rounded-xl bg-paper p-3"><span class="block font-display text-2xl text-gold-500">2</span>{{ __('Upload PDF or photo') }}</li>
            <li class="rounded-xl bg-paper p-3"><span class="block font-display text-2xl text-gold-500">3</span>{{ __('Pay & collect here') }}</li>
        </ol>
        <p class="mt-6 text-2xl font-semibold" lang="mr">स्कॅन करा · फाइल पाठवा · प्रिंट घ्या</p>
        <p class="mt-6 break-all text-sm text-zinc-500">{{ route('scan-print.customer') }}</p>
    </main>
    <section class="screen-only mx-auto mt-5 max-w-xl rounded-2xl border border-zinc-200 bg-white p-5 text-sm">
        <h2 class="font-semibold">{{ __('Current rates · A4 per page (not printed on the poster)') }}</h2>
        <p class="mt-1">{{ __('Black & white') }}: {{ $rates['bw'] === null ? __('Not set') : '₹'.number_format($rates['bw'] / 100, 2) }} · {{ __('Colour') }}: {{ $rates['colour'] === null ? __('Not set') : '₹'.number_format($rates['colour'] / 100, 2) }}</p>
        @unless($enabled)<p role="alert" class="mt-2 text-red-700">{{ __('Customer uploads are switched off. Turn them on in Settings → Scan & Print before displaying this poster.') }}</p>@endunless
        @if ($rates['bw'] === null || $rates['colour'] === null)<p class="mt-2 text-amber-700">{{ __('A rate is missing: check the per-page printing services in Services & prices.') }}</p>@endif
    </section>
</body>
</html>

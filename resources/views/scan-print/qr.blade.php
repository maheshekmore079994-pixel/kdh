<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Shop upload QR · Khadavli Digital Hub</title>
    @vite(['resources/css/app.css'])
    <style>
        @page { size: A4 portrait; margin: 15mm; }
        @media print { .screen-only { display: none !important; } main { margin: 0 auto !important; box-shadow: none !important; border: 0 !important; } body { background: white !important; } }
    </style>
</head>
<body class="min-h-screen bg-zinc-100 p-5 text-zinc-900">
    <nav class="screen-only mx-auto mb-4 flex max-w-xl flex-wrap justify-between gap-3">
        <a class="underline" href="{{ route('scan-print.index') }}">Back to orders</a>
        <button type="button" data-print-qr class="rounded bg-blue-700 px-4 py-2 font-semibold text-white">Print QR poster</button>
    </nav>
    <main class="mx-auto max-w-xl rounded-xl border bg-white p-8 text-center shadow-sm">
        <img src="{{ asset('images/brand/kdh-master-emblem.webp') }}" class="mx-auto h-24 w-24 object-contain" alt="Khadavli Digital Hub">
        <p class="mt-2 text-lg font-semibold">Khadavli Digital Hub</p>
        <h1 class="mt-5 text-4xl font-bold">Scan &amp; Print</h1>
        <p class="mt-2 text-lg">Scan with your phone camera to upload documents.</p>
        <div class="mx-auto my-5 flex w-fit justify-center bg-white p-4">{!! $qr !!}</div>
        <p class="text-xl font-semibold" lang="mr">स्कॅन करा · फाइल पाठवा · प्रिंट घ्या</p>
        <p class="mt-5 break-all text-sm">{{ route('scan-print.customer') }}</p>
    </main>
    <section class="screen-only mx-auto mt-5 max-w-xl rounded-xl border bg-white p-5">
        <h2 class="font-semibold">Service master rates · A4 per page</h2>
        <p>Black &amp; white: {{ $rates['bw'] === null ? 'Unavailable' : '₹'.number_format($rates['bw'] / 100, 2) }}</p>
        <p>Colour: {{ $rates['colour'] === null ? 'Unavailable' : '₹'.number_format($rates['colour'] / 100, 2) }}</p>
        @unless(config('scan-print.enabled'))<p role="alert">Uploads are disabled. Enable and verify before displaying this poster.</p>@endunless
        @if ($rates['bw'] === null || $rates['colour'] === null)<p>Check the active per-page printing services in the catalogue.</p>@endif
        <p class="mt-2 text-sm">The QR uses the permanent public upload URL. Prices are deliberately not printed on the poster.</p>
    </section>
    <script src="{{ asset('js/scan-print-operator.js') }}" defer></script>
</body>
</html>

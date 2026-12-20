<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <meta name="robots" content="noindex, nofollow">
    <title>Prepare prints · Khadavli Digital Hub</title>
    @vite(['resources/css/app.css', 'resources/js/scan-print-editor.js'])
</head>
<body class="min-h-screen bg-zinc-100 text-zinc-900">
<main class="mx-auto max-w-2xl space-y-4 p-4 sm:p-8">
    <div class="flex items-center gap-3">
        <img src="{{ asset('images/brand/kdh-master-emblem.webp') }}" class="h-14 w-14 object-contain" alt="Khadavli Digital Hub">
        <div><h1 class="text-2xl font-bold">Prepare your prints</h1><p class="text-sm text-zinc-600">Khadavli Digital Hub · A4</p></div>
    </div>
    @if ($existingOrder)
        <div class="rounded-xl bg-white p-5">
            <a class="font-semibold underline" href="{{ route('scan-print.status', $token) }}">View your current order</a>
            <p>Start a new order to prepare more documents.</p>
        </div>
    @elseif ($rates['bw'] === null && $rates['colour'] === null)
        <p class="rounded-xl bg-white p-5">Online printing is currently unavailable.</p>
    @else
        <section data-print-editor data-token="{{ $token }}" data-csrf="{{ csrf_token() }}" data-prepare="{{ route('scan-print.prepare-batch') }}" data-confirm="{{ route('scan-print.confirm-draft') }}" class="space-y-4">
            <div class="rounded-xl bg-white p-4 shadow-sm">
                <label class="block font-semibold" for="print-editor-files">Add documents</label>
                <p class="mb-2 text-sm text-zinc-600">PDF, JPG, PNG · Up to 10 files, 10 MB each and 30 MB total.</p>
                <input id="print-editor-files" data-files multiple type="file" accept=".pdf,.jpg,.jpeg,.png" class="block w-full min-w-0 rounded-lg border p-2">
                <p data-editor-message role="status" class="mt-2 text-sm text-zinc-700"></p>
                <div data-items class="mt-3 grid gap-3"></div>
            </div>
            <div class="grid gap-4 rounded-xl bg-white p-4 shadow-sm">
                <h2 class="font-semibold">Print settings</h2>
                <label class="grid gap-1 text-sm">Apply print type to all documents
                    <select data-colour class="rounded-lg border p-2">
                        @if ($rates['bw'] !== null)<option value="bw" data-rate="{{ $rates['bw'] }}">Black & white — ₹{{ number_format($rates['bw'] / 100, 2) }}/page</option>@endif
                        @if ($rates['colour'] !== null)<option value="colour" data-rate="{{ $rates['colour'] }}">Colour — ₹{{ number_format($rates['colour'] / 100, 2) }}/page</option>@endif
                    </select>
                </label>
                <label class="grid gap-1 text-sm">Apply copies to all documents
                    <input data-copies type="number" min="1" max="20" value="1" class="rounded-lg border p-2">
                </label>
                <p class="text-xs text-zinc-600">Change print type and copies on individual documents above. All pages fit A4 with safe margins. Prepared PDFs may total up to 10 MB.</p>
                <label class="flex items-start gap-2 text-sm"><input data-consent type="checkbox" class="mt-1"> I allow KDH to process these documents for printing. Unconfirmed previews expire after 15 minutes; submitted documents expire within 24 hours.</label>
                <button type="button" data-prepare-button disabled class="rounded-lg bg-blue-700 px-4 py-3 font-semibold text-white disabled:opacity-50">Preview &amp; calculate total</button>
            </div>
            <dialog data-customer-preview class="m-auto max-h-[92dvh] w-[min(96vw,42rem)] overflow-auto rounded-xl bg-white p-4 text-zinc-900 shadow-xl backdrop:bg-black/60">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="text-xl font-bold">Check print preview</h2>
                    <button type="button" data-close-preview class="rounded-lg border px-3 py-2">Edit</button>
                </div>
                <div class="mt-3 flex items-center justify-between gap-2">
                    <button type="button" data-preview-prev class="rounded border px-3 py-2 disabled:opacity-40">Previous</button>
                    <span data-preview-position class="text-sm"></span>
                    <button type="button" data-preview-next class="rounded border px-3 py-2 disabled:opacity-40">Next</button>
                </div>
                <p data-preview-part class="mt-2 text-sm font-medium"></p>
                <p data-preview-message role="status" class="mt-2 text-sm"></p>
                <div class="mt-3 rounded bg-zinc-200 p-2">
                    <img data-preview-image alt="Final A4 print page" hidden class="mx-auto max-h-[58dvh] max-w-full object-contain">
                </div>
                <p data-quote class="mt-3 text-xl font-bold"></p>
                <p class="text-xs text-zinc-600">Preview is generated from the same PDF stored for printing. Check every page: PDF annotations or forms may not appear. Physical margins and colour may vary by printer. Quote valid for 15 minutes.</p>
                <div class="mt-3 grid gap-3">
                    <label class="grid gap-1 text-sm">Pickup name (optional)<input data-pickup maxlength="40" autocomplete="off" class="rounded border p-2"></label>
                    <label class="grid gap-1 text-sm">Payment
                        <select data-payment class="rounded border p-2"><option value="cash">Cash at shop</option>@if ($upiAvailable)<option value="upi">UPI (PhonePe or other UPI app)</option>@endif</select>
                    </label>
                    <label class="flex items-start gap-2 text-sm"><input type="checkbox" data-approved class="mt-1"> I checked the preview and approve this print order.</label>
                    <button type="button" data-confirm-button disabled class="rounded-lg bg-green-700 px-4 py-3 font-semibold text-white disabled:opacity-50">Confirm order</button>
                </div>
            </dialog>
        </section>
        <noscript>Enable JavaScript to prepare multiple documents, or use the basic upload.</noscript>
    @endif
    <a class="block text-sm underline" href="{{ route('scan-print.customer') }}">Basic single-file upload</a>
    @if ($existingOrder)
        <form method="POST" action="{{ route('scan-print.new') }}">@csrf<button class="text-sm underline">Start a new order</button></form>
    @endif
</main>
</body>
</html>

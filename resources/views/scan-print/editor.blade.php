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
<main class="mx-auto max-w-3xl space-y-4 p-4 pb-8 sm:p-8">
    <div class="flex items-center gap-3">
        <img src="{{ asset('images/brand/kdh-master-emblem.webp') }}" class="h-14 w-14 object-contain" alt="Khadavli Digital Hub">
        <div><h1 class="text-2xl font-bold">Scan &amp; Print</h1><p class="text-sm text-zinc-600">Khadavli Digital Hub · A4 prints</p></div>
    </div>
    @if ($rates['bw'] !== null || $rates['colour'] !== null)
        <div class="flex flex-wrap gap-x-4 gap-y-1 text-sm text-zinc-600">
            @if ($rates['bw'] !== null)<span>B&amp;W <strong class="text-zinc-900">₹{{ number_format($rates['bw'] / 100, 2) }}</strong>/page</span>@endif
            @if ($rates['colour'] !== null)<span>Colour <strong class="text-zinc-900">₹{{ number_format($rates['colour'] / 100, 2) }}</strong>/page</span>@endif
        </div>
    @endif
    @if ($existingOrder)
        <div class="rounded-xl bg-white p-5">
            <a class="font-semibold underline" href="{{ route('scan-print.status', $token) }}">View your current order</a>
            <p>Start a new order to prepare more documents.</p>
        </div>
    @elseif ($rates['bw'] === null && $rates['colour'] === null)
        <p class="rounded-xl bg-white p-5">Online printing is currently unavailable.</p>
    @else
        <section data-print-editor data-token="{{ $token }}" data-csrf="{{ csrf_token() }}" data-prepare="{{ route('scan-print.prepare-batch') }}" data-confirm="{{ route('scan-print.confirm-draft') }}" class="space-y-4">
            <div class="rounded-2xl bg-white p-4 shadow-sm sm:p-5">
                <label for="print-editor-files" class="flex cursor-pointer flex-col items-center rounded-xl border-2 border-dashed border-blue-200 bg-blue-50 px-4 py-5 text-center font-semibold text-blue-800 focus-within:ring-2 focus-within:ring-blue-600">
                    <span class="text-2xl" aria-hidden="true">+</span>
                    <span data-add-label>Choose files</span>
                    <span class="mt-1 text-xs font-normal text-zinc-600">PDF, JPG, PNG · Up to 10 files, 10 MB each, 30 MB total</span>
                    <input id="print-editor-files" data-files multiple type="file" accept=".pdf,.jpg,.jpeg,.png" class="sr-only">
                </label>
                <p data-editor-message role="status" class="mt-2 text-sm text-zinc-700"></p>
                <div data-items class="mt-2 divide-y divide-zinc-200"></div>
            </div>
            <div data-settings hidden class="space-y-4 rounded-2xl bg-white p-4 shadow-sm sm:p-5">
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <label class="grid gap-1 text-sm font-medium">Print type (all files)
                        <select data-colour class="w-full rounded-lg border border-zinc-300 bg-white p-3">
                            @if ($rates['bw'] !== null)<option value="bw" data-rate="{{ $rates['bw'] }}">Black &amp; white — ₹{{ number_format($rates['bw'] / 100, 2) }}/page</option>@endif
                            @if ($rates['colour'] !== null)<option value="colour" data-rate="{{ $rates['colour'] }}">Colour — ₹{{ number_format($rates['colour'] / 100, 2) }}/page</option>@endif
                        </select>
                    </label>
                    <label class="grid gap-1 text-sm font-medium">Copies (all files)
                        <input data-copies type="number" min="1" max="20" value="1" inputmode="numeric" class="w-full rounded-lg border border-zinc-300 p-3">
                    </label>
                </div>
                <div class="flex items-center justify-between gap-3 border-t border-zinc-200 pt-3">
                    <div><p class="text-sm text-zinc-600">Estimated total</p><p data-estimate class="text-2xl font-bold" aria-live="polite">₹0.00</p></div>
                    <p data-sheet-count class="text-right text-sm text-zinc-600"></p>
                </div>
                <label class="flex items-start gap-2 text-sm"><input data-consent type="checkbox" class="mt-1"> I agree that KDH may process my files for printing. Unconfirmed previews expire in 15 minutes and submitted files within 24 hours.</label>
                <button type="button" data-prepare-button disabled class="w-full rounded-xl bg-blue-700 px-4 py-3 font-semibold text-white disabled:opacity-50">Review prints</button>
            </div>
            <dialog data-edit-dialog aria-labelledby="edit-document-title" class="m-auto max-h-[92dvh] w-[min(96vw,34rem)] overflow-auto rounded-2xl bg-white p-4 text-zinc-900 shadow-xl backdrop:bg-black/60">
                <div class="flex items-center justify-between gap-3">
                    <h2 id="edit-document-title" class="text-lg font-bold">Edit document</h2>
                    <button type="button" data-edit-done class="rounded-lg bg-blue-700 px-4 py-2 font-semibold text-white">Done</button>
                </div>
                <div data-edit-content class="mt-3 space-y-3"></div>
            </dialog>
            <dialog data-customer-preview class="m-auto max-h-[92dvh] w-[min(96vw,42rem)] overflow-auto rounded-xl bg-white p-4 text-zinc-900 shadow-xl backdrop:bg-black/60">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="text-xl font-bold">Review &amp; order</h2>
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
                    <button type="button" data-confirm-button disabled class="rounded-lg bg-green-700 px-4 py-3 font-semibold text-white disabled:opacity-50">Approve &amp; send order</button>
                </div>
            </dialog>
        </section>
        <noscript>Enable JavaScript to prepare multiple documents, or use the basic upload.</noscript>
    @endif
    <a class="block text-sm text-zinc-600 underline" href="{{ route('scan-print.basic') }}">Basic upload (manual printing)</a>
    @if ($existingOrder)
        <form method="POST" action="{{ route('scan-print.new') }}">@csrf<button class="text-sm underline">Start a new order</button></form>
    @endif
</main>
</body>
</html>

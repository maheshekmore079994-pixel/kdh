<x-scan-print.layout :title="__('Prepare your prints')" :business="$business">
    <x-slot:head>@vite(['resources/js/scan-print-editor.js'])</x-slot:head>

    <h1 class="font-display text-3xl font-extrabold tracking-tight">{{ __('Prepare your prints') }}</h1>
    <p class="mt-2 text-zinc-600">{{ __('Add several PDFs or photos, set colour and copies per document, check every A4 page, then send one order.') }}</p>

    @if ($existingOrder)
        <div class="mt-5 rounded-2xl border border-gold-300 bg-gold-50 p-4">
            <a class="font-semibold underline" href="{{ route('scan-print.status', $token) }}">{{ __('You already have an order from this phone. Tap to see its status.') }}</a>
            <p class="mt-1 text-sm text-zinc-600">{{ __('Start a new order to prepare more documents.') }}</p>
            <form method="POST" action="{{ route('scan-print.new') }}" class="mt-3">@csrf<button class="text-sm underline">{{ __('Start a new order') }}</button></form>
        </div>
    @elseif ($rates['bw'] === null && $rates['colour'] === null)
        <p role="status" class="mt-5 rounded-2xl bg-white p-5 shadow-sm">{{ __('Online printing is currently unavailable. Please contact the shop operator.') }}</p>
    @else
        <section data-print-editor data-token="{{ $token }}" data-csrf="{{ csrf_token() }}" data-prepare="{{ route('scan-print.prepare-batch') }}" data-confirm="{{ route('scan-print.confirm-draft') }}" class="mt-5 space-y-4">
            <div class="rounded-2xl bg-white p-4 shadow-sm">
                <span class="kdh-eyebrow">{{ __('Step 1 · Documents') }}</span>
                <label class="mt-2 block" for="print-editor-files">
                    <span class="flex cursor-pointer items-center gap-3 rounded-xl border-2 border-dashed border-zinc-300 p-4 hover:border-gold-400">
                        <span class="grid size-11 shrink-0 place-items-center rounded-full bg-gold-100 text-gold-600" aria-hidden="true">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" class="size-6"><path stroke-linecap="round" stroke-linejoin="round" d="M12 16.5V9.75m0 0 3 3m-3-3-3 3M6.75 19.5a4.5 4.5 0 0 1-1.41-8.775 5.25 5.25 0 0 1 10.233-2.33 3 3 0 0 1 3.758 3.848A3.752 3.752 0 0 1 18 19.5H6.75Z" /></svg>
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block font-semibold">{{ __('Tap to add PDFs or photos') }}</span>
                            <span class="block text-xs text-zinc-500">{{ __('Up to 10 files · 10 MB each · 30 MB total') }}</span>
                        </span>
                    </span>
                    <input id="print-editor-files" data-files multiple type="file" accept=".pdf,.jpg,.jpeg,.png" class="sr-only">
                </label>
                <p data-editor-message role="status" class="mt-2 text-sm text-zinc-700"></p>
                <div data-items class="mt-3 grid gap-3"></div>
            </div>

            <div class="grid gap-4 rounded-2xl bg-white p-4 shadow-sm">
                <span class="kdh-eyebrow">{{ __('Step 2 · Print settings for all documents') }}</span>
                <label class="grid gap-1 text-sm font-medium">{{ __('Print type') }}
                    <select data-colour class="rounded-xl border border-zinc-300 bg-white p-3">
                        @if ($rates['bw'] !== null)<option value="bw" data-rate="{{ $rates['bw'] }}">{{ __('Black & white') }} — ₹{{ number_format($rates['bw'] / 100, 2) }}/{{ __('page') }}</option>@endif
                        @if ($rates['colour'] !== null)<option value="colour" data-rate="{{ $rates['colour'] }}">{{ __('Colour') }} — ₹{{ number_format($rates['colour'] / 100, 2) }}/{{ __('page') }}</option>@endif
                    </select>
                </label>
                <label class="grid gap-1 text-sm font-medium">{{ __('Copies') }}
                    <input data-copies type="number" min="1" max="20" value="1" class="rounded-xl border border-zinc-300 bg-white p-3">
                </label>
                <p class="text-xs text-zinc-500">{{ __('You can change print type, copies, rotation and crop on each document above. Every page is fitted to A4 with safe margins.') }}</p>
                <label class="flex items-start gap-3 text-xs text-zinc-600"><input data-consent type="checkbox" class="mt-0.5 rounded border-zinc-300 text-gold-500"> <span>{{ __('I allow :shop to process these documents for printing. Unconfirmed previews expire after 15 minutes; sent documents are deleted within 24 hours.', ['shop' => ($business['name'] ?? '') ?: config('app.name')]) }}</span></label>
                <button type="button" data-prepare-button disabled class="w-full rounded-2xl bg-gold-400 px-4 py-4 font-display text-lg font-extrabold text-ink shadow-sm hover:bg-gold-300 disabled:opacity-50">{{ __('Preview & calculate total') }}</button>
            </div>

            <dialog data-customer-preview class="m-auto max-h-[92dvh] w-[min(96vw,42rem)] overflow-auto rounded-2xl bg-white p-4 text-zinc-900 shadow-xl backdrop:bg-black/60">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="font-display text-xl font-extrabold">{{ __('Check every page') }}</h2>
                    <button type="button" data-close-preview class="rounded-xl border border-zinc-300 px-3 py-2 text-sm font-semibold">{{ __('Edit') }}</button>
                </div>
                <div class="mt-3 flex items-center justify-between gap-2">
                    <button type="button" data-preview-prev class="rounded-xl border border-zinc-300 px-3 py-2 text-sm disabled:opacity-40">{{ __('Previous') }}</button>
                    <span data-preview-position class="kdh-money text-sm"></span>
                    <button type="button" data-preview-next class="rounded-xl border border-zinc-300 px-3 py-2 text-sm disabled:opacity-40">{{ __('Next') }}</button>
                </div>
                <p data-preview-part class="mt-2 text-sm font-medium"></p>
                <p data-preview-message role="status" class="mt-2 text-sm"></p>
                <div class="mt-3 rounded-xl bg-zinc-100 p-2">
                    <img data-preview-image alt="{{ __('Final A4 print page') }}" hidden class="mx-auto max-h-[58dvh] max-w-full object-contain">
                </div>
                <p data-quote class="mt-3 font-display text-2xl font-extrabold"></p>
                <p class="text-xs text-zinc-500">{{ __('The preview is made from the exact PDF we will print. Check every page: annotations or form fields may not appear. Margins and colours vary slightly by printer. Quote valid for 15 minutes.') }}</p>
                <div class="mt-3 grid gap-3">
                    <label class="grid gap-1 text-sm font-medium">{{ __('Your name (optional)') }}<input data-pickup maxlength="40" autocomplete="given-name" class="rounded-xl border border-zinc-300 p-3"></label>
                    <label class="grid gap-1 text-sm font-medium">{{ __('Payment') }}
                        <select data-payment class="rounded-xl border border-zinc-300 bg-white p-3">@foreach ($paymentOptions as $option)<option value="{{ $option }}">{{ ['online' => __('Pay online (UPI, cards, net banking)'), 'cash' => __('Cash at counter'), 'upi' => __('UPI to the shop')][$option] }}</option>@endforeach</select>
                    </label>
                    <label class="flex items-start gap-3 text-sm"><input type="checkbox" data-approved class="mt-0.5 rounded border-zinc-300 text-gold-500"> <span>{{ __('I checked the preview and approve this print order.') }}</span></label>
                    <button type="button" data-confirm-button disabled class="w-full rounded-2xl bg-ink px-4 py-4 font-display text-lg font-extrabold text-white disabled:opacity-50">{{ __('Send for printing') }}</button>
                </div>
            </dialog>
        </section>
        <noscript><p class="mt-4 rounded-2xl bg-amber-50 p-4 text-sm">{{ __('Enable JavaScript to prepare several documents, or use the single-file upload.') }}</p></noscript>
    @endif

    <p class="mt-6 text-center"><a class="text-sm text-zinc-500 underline" href="{{ route('scan-print.customer') }}">{{ __('Send one file instead') }}</a></p>
</x-scan-print.layout>

@php($businessName = ($business['name'] ?? '') ?: config('app.name'))
<x-scan-print.layout :title="__('Scan & Print')" :business="$business">
    <x-slot:head>@vite(['resources/js/scan-print-quick.js'])</x-slot:head>
    @if ($existingOrder)
        <a href="{{ route('scan-print.status', $token) }}" class="mb-4 flex items-center justify-between gap-3 rounded-2xl border border-gold-300 bg-gold-50 px-4 py-3 text-sm font-semibold text-zinc-900">
            <span>{{ __('You already have an order from this phone. Tap to see its status.') }}</span>
            <span aria-hidden="true">→</span>
        </a>
    @endif

    <h1 class="font-display text-3xl font-extrabold tracking-tight">{{ __('Print from your phone') }}</h1>
    <p class="mt-2 text-zinc-600">{{ __('Choose a PDF or photo, pick black & white or colour, pay online from your phone, and collect the print at the counter.') }}</p>

    @unless($existingOrder)
        @if($rates['bw'] !== null || $rates['colour'] !== null)
            <a href="{{ route('scan-print.editor') }}" class="mt-4 flex items-center justify-between gap-3 rounded-2xl bg-ink px-4 py-4 text-white shadow-sm">
                <span><span class="block font-display text-base font-extrabold">{{ __('Several files or photos?') }}</span><span class="block text-xs text-white/70">{{ __('Combine PDFs and photos onto A4, rotate, crop and preview before you send.') }}</span></span>
                <span class="shrink-0 rounded-full bg-gold-400 px-3 py-1 text-xs font-bold text-ink">{{ __('Open editor') }}</span>
            </a>
            <p class="mt-2 text-center text-xs text-zinc-500">{{ __('Or send one file quickly below.') }}</p>
        @endif
    @endunless

    <ol class="mt-4 grid grid-cols-3 gap-2 text-center text-xs font-semibold text-zinc-600">
        <li class="rounded-xl bg-white p-3 shadow-sm"><span class="block font-display text-lg text-gold-500">1</span>{{ __('Upload') }}</li>
        <li class="rounded-xl bg-white p-3 shadow-sm"><span class="block font-display text-lg text-gold-500">2</span>{{ __('Show order no.') }}</li>
        <li class="rounded-xl bg-white p-3 shadow-sm"><span class="block font-display text-lg text-gold-500">3</span>{{ __('Pay & collect') }}</li>
    </ol>

    @if ($errors->any())
        <ul role="alert" class="mt-4 space-y-1 rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    @endif

    @if ($rates['bw'] === null && $rates['colour'] === null)
        <p role="status" class="mt-6 rounded-2xl bg-white p-5 shadow-sm">{{ __('Online printing is currently unavailable. Please contact the shop operator.') }}</p>
    @else
    @php($defaultColour = old('colour', $rates['bw'] !== null ? 'bw' : 'colour'))
    <form method="POST" enctype="multipart/form-data" action="{{ route('scan-print.store') }}" class="mt-6 space-y-5" data-quick-upload data-token="{{ $token }}" data-csrf="{{ csrf_token() }}" data-prepare="{{ route('scan-print.prepare-batch') }}" data-confirm="{{ route('scan-print.confirm-draft') }}"
          x-data="{
              rates: { bw: {{ $rates['bw'] ?? 'null' }}, colour: {{ $rates['colour'] ?? 'null' }} },
              colour: '{{ $defaultColour }}', copies: {{ (int) old('copies', 1) ?: 1 }}, first: '{{ old('first_page') }}', last: '{{ old('last_page') }}',
              fileName: '', fileSize: 0, isPdf: false,
              pick(e) { const f = e.target.files[0]; this.fileName = f ? f.name : ''; this.fileSize = f ? f.size : 0; this.isPdf = !!f && (f.type === 'application/pdf' || /\.pdf$/i.test(f.name)); },
              pages() { const a = parseInt(this.first) || 1; const b = parseInt(this.last) || a; return (this.first !== '' || this.last !== '') && b >= a ? b - a + 1 : null; },
              estimate() { const r = this.rates[this.colour]; if (r === null || r === undefined) return null; const p = this.pages(); const c = Math.max(1, parseInt(this.copies) || 1); return p === null ? { perPage: r * c / 100, open: true } : { perPage: r * c * p / 100, open: false }; },
              rupees(n) { return '₹' + n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
          }">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        <section class="rounded-2xl bg-white p-4 shadow-sm">
            <label class="block">
                <span class="kdh-eyebrow">{{ __('Step 1 · File') }}</span>
                <span class="mt-2 flex cursor-pointer items-center gap-3 rounded-xl border-2 border-dashed border-zinc-300 p-4 hover:border-gold-400">
                    <span class="grid size-11 shrink-0 place-items-center rounded-full bg-gold-100 text-gold-600" aria-hidden="true">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" class="size-6"><path stroke-linecap="round" stroke-linejoin="round" d="M12 16.5V9.75m0 0 3 3m-3-3-3 3M6.75 19.5a4.5 4.5 0 0 1-1.41-8.775 5.25 5.25 0 0 1 10.233-2.33 3 3 0 0 1 3.758 3.848A3.752 3.752 0 0 1 18 19.5H6.75Z" /></svg>
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold" x-text="fileName || '{{ __('Tap to choose a PDF or photo') }}'"></span>
                        <span class="block text-xs text-zinc-500" x-text="fileName ? (fileSize / 1024 / 1024).toFixed(1) + ' MB' : '{{ __('PDF, JPG or PNG · up to 10 MB') }}'"></span>
                    </span>
                    <input required type="file" name="document" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" class="sr-only" x-on:change="pick($event)">
                </span>
            </label>
        </section>

        <section class="rounded-2xl bg-white p-4 shadow-sm">
            <span class="kdh-eyebrow">{{ __('Step 2 · How to print') }}</span>
            <div class="mt-2 grid grid-cols-2 gap-2">
                @foreach (['bw' => __('Black & white'), 'colour' => __('Colour')] as $key => $label)
                    @if ($rates[$key] !== null)
                        <label class="cursor-pointer rounded-xl border-2 p-3 text-center" :class="colour === '{{ $key }}' ? 'border-ink bg-ink text-white' : 'border-zinc-200'">
                            <input type="radio" name="colour" value="{{ $key }}" class="sr-only" x-model="colour" required>
                            <span class="block font-semibold">{{ $label }}</span>
                            <span class="block text-xs opacity-75">₹{{ number_format($rates[$key] / 100, 2) }} {{ __('per page') }}</span>
                        </label>
                    @endif
                @endforeach
            </div>

            <div class="mt-4 grid grid-cols-3 gap-3">
                <label class="col-span-1 block text-sm font-medium">{{ __('Copies') }}
                    <input type="number" name="copies" min="1" max="20" required x-model="copies" class="mt-1 w-full rounded-xl border border-zinc-300 bg-white p-3 text-lg font-semibold">
                </label>
                <fieldset class="col-span-2">
                    <legend class="text-sm font-medium">{{ __('Pages (optional)') }}</legend>
                    <div class="mt-1 grid grid-cols-2 gap-2">
                        <input type="number" name="first_page" min="1" max="200" x-model="first" class="w-full rounded-xl border border-zinc-300 bg-white p-3" placeholder="{{ __('From') }}" aria-label="{{ __('From page') }}">
                        <input type="number" name="last_page" min="1" max="200" x-model="last" class="w-full rounded-xl border border-zinc-300 bg-white p-3" placeholder="{{ __('To') }}" aria-label="{{ __('To page') }}">
                    </div>
                </fieldset>
            </div>
            <p class="mt-2 text-xs text-zinc-500">{{ __('A4, single-sided. Leave pages blank to print the whole file. A photo counts as one page.') }}</p>
        </section>

        <section class="rounded-2xl bg-white p-4 shadow-sm">
            <span class="kdh-eyebrow">{{ __('Step 3 · Pickup & payment') }}</span>
            <label class="mt-2 block text-sm font-medium">{{ __('Your name (optional)') }}
                <input type="text" name="pickup_name" maxlength="40" autocomplete="given-name" value="{{ old('pickup_name') }}" placeholder="{{ __('So we can call you when it is ready') }}" class="mt-1 w-full rounded-xl border border-zinc-300 bg-white p-3">
            </label>
            @php($paymentLabels = ['online' => [__('Pay online'), __('UPI · cards · net banking')], 'cash' => [__('Cash at counter'), __('Pay when you collect')], 'upi' => [__('UPI to the shop'), __('Operator checks the money')]])
            @if ($paymentOptions === [])
                <p role="alert" class="mt-3 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm">{{ __('Online payment is being set up. Please ask at the counter before uploading.') }}</p>
            @else
                <div class="mt-3 grid gap-2 {{ count($paymentOptions) > 1 ? 'grid-cols-2' : '' }}" x-data="{ method: '{{ old('payment_method', $paymentOptions[0]) }}' }">
                    @foreach ($paymentOptions as $option)
                        <label class="cursor-pointer rounded-xl border-2 p-3 text-center text-sm font-semibold" :class="method === '{{ $option }}' ? 'border-ink' : 'border-zinc-200'">
                            <input type="radio" name="payment_method" value="{{ $option }}" class="sr-only" x-model="method">{{ $paymentLabels[$option][0] }}
                            <span class="mt-0.5 block text-[11px] font-normal text-zinc-500">{{ $paymentLabels[$option][1] }}</span>
                        </label>
                    @endforeach
                </div>
                @if ($testMode && in_array('online', $paymentOptions, true))<p class="mt-2 text-xs font-semibold text-amber-700">{{ __('Test mode: online payments use the Razorpay sandbox and move no real money.') }}</p>@endif
            @endif
        </section>

        <div class="rounded-2xl bg-ink p-4 text-white">
            <template x-if="estimate()">
                <div class="flex items-end justify-between gap-3">
                    <div>
                        <p class="text-xs uppercase tracking-wide text-white/60" x-text="estimate().open ? '{{ __('Estimate per page of the file') }}' : '{{ __('Estimated total') }}'"></p>
                        <p class="font-display text-3xl font-extrabold" x-text="rupees(estimate().perPage)"></p>
                    </div>
                    <p class="max-w-[12rem] text-right text-xs text-white/60">{{ __('Final amount is confirmed after we count the pages in your file.') }}</p>
                </div>
            </template>
            <template x-if="!estimate()"><p class="text-sm text-white/70">{{ __('Choose a print type to see the price.') }}</p></template>
        </div>

        <label class="flex items-start gap-3 text-xs text-zinc-600">
            <input type="checkbox" name="consent" value="1" required class="mt-0.5 rounded border-zinc-300 text-gold-500">
            <span>{{ __('I allow :shop to open this file to print it. The file and my name are deleted after 24 hours. I have the right to print this document.', ['shop' => $businessName]) }}</span>
        </label>

        <p data-quick-status hidden role="status" class="rounded-xl bg-white p-3 text-center text-sm font-semibold text-zinc-700 shadow-sm"></p>
        <button data-quick-submit class="w-full rounded-2xl bg-gold-400 px-4 py-4 font-display text-lg font-extrabold text-ink shadow-sm hover:bg-gold-300 disabled:opacity-60">{{ __('Send for printing') }}</button>
    </form>
    @endif

    <form action="{{ route('scan-print.new') }}" method="POST" class="mt-6 text-center">@csrf<button class="text-sm text-zinc-500 underline">{{ __('Start a new order instead') }}</button></form>
</x-scan-print.layout>

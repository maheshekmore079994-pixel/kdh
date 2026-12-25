<div x-data="pdfCompressor" wire:ignore class="flex min-h-screen flex-col gap-3 p-3" x-cloak>
    <header class="flex shrink-0 flex-wrap items-center gap-3 rounded-xl border border-zinc-200 bg-white px-3 py-2 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
        <flux:button :href="route('tools.index')" wire:navigate variant="ghost" icon="arrow-left">{{ __('Back to Operator Tools') }}</flux:button>
        <span class="hidden h-7 w-px bg-zinc-200 dark:bg-zinc-700 sm:block"></span>
        <div class="flex items-center gap-2"><flux:heading size="lg">{{ __('PDF Compressor') }}</flux:heading><span class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-semibold text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">{{ __('Private · browser only') }}</span></div>
        <p class="hidden text-[11px] text-zinc-500 md:block">{{ __('Shrink a scan or form under a portal upload limit. The file never leaves this PC.') }}</p>
    </header>

    <main class="grid flex-1 gap-3 lg:grid-cols-[minmax(0,1fr)_340px]">
        <section class="space-y-4 rounded-xl border border-zinc-200 bg-white p-4 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
            <label class="block cursor-pointer rounded-xl border-2 border-dashed border-zinc-300 p-6 text-center transition hover:border-gold-400 dark:border-zinc-600">
                <input type="file" accept="application/pdf,.pdf" class="sr-only" data-pdf-compress-input x-on:change="pick($event)" x-bind:disabled="busy">
                <flux:icon.document-arrow-down class="mx-auto size-8 text-gold-500" />
                <p class="mt-2 text-sm font-semibold" x-text="file ? name : '{{ __('Choose a PDF (up to 50 MB, 100 pages)') }}'"></p>
                <p class="mt-1 text-xs text-zinc-500" x-text="file ? `${pages} page(s) · ${format(inputBytes)}` : '{{ __('Scans, forms, certificates. Password-protected PDFs are not supported.') }}'"></p>
            </label>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <p class="mb-1 text-sm font-medium">{{ __('Size limit of the portal') }}</p>
                    <div class="flex flex-wrap gap-1.5">
                        <template x-for="p in presets" :key="p.kb">
                            <button type="button" class="rounded-lg border px-2.5 py-1 text-xs font-semibold transition" :class="!useCustom && targetKb === p.kb ? 'border-gold-400 bg-gold-50 text-ink dark:bg-gold-400/10 dark:text-gold-200' : 'border-zinc-300 text-zinc-600 hover:border-zinc-400 dark:border-zinc-600 dark:text-zinc-300'" x-on:click="useCustom = false; targetKb = p.kb" x-text="p.label"></button>
                        </template>
                        <button type="button" class="rounded-lg border px-2.5 py-1 text-xs font-semibold transition" :class="useCustom ? 'border-gold-400 bg-gold-50 text-ink dark:bg-gold-400/10 dark:text-gold-200' : 'border-zinc-300 text-zinc-600 hover:border-zinc-400 dark:border-zinc-600 dark:text-zinc-300'" x-on:click="useCustom = true">{{ __('Custom') }}</button>
                    </div>
                    <div x-show="useCustom" class="mt-2 flex items-center gap-2 text-sm"><input type="number" min="20" step="10" x-model="customKb" placeholder="e.g. 150" class="w-28 rounded-lg border border-zinc-300 px-2 py-1.5 text-sm dark:border-zinc-600 dark:bg-zinc-800"><span class="text-zinc-500">KB</span></div>
                </div>
                <div class="space-y-3">
                    <label class="block text-sm font-medium">{{ __('Maximum sharpness') }}
                        <select x-model.number="maxDpi" class="mt-1 w-full rounded-lg border border-zinc-300 px-2 py-1.5 text-sm dark:border-zinc-600 dark:bg-zinc-800">
                            <option value="200">{{ __('200 DPI · crisp small print') }}</option>
                            <option value="150">{{ __('150 DPI · normal forms (recommended)') }}</option>
                            <option value="100">{{ __('100 DPI · smallest files') }}</option>
                        </select>
                    </label>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" x-model="grayscale" class="rounded border-zinc-300"> {{ __('Convert to black & white (smaller, fine for text documents)') }}</label>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <flux:button variant="primary" icon="arrow-down-on-square-stack" data-pdf-compress-run x-on:click="compress" x-bind:disabled="busy || !file"><span x-text="busy ? '{{ __('Working…') }}' : '{{ __('Compress') }}'"></span></flux:button>
                <span class="text-xs text-zinc-500">{{ __('Target') }}: <b x-text="targetLabel"></b></span>
                <span x-show="progress" class="text-xs text-zinc-500" x-text="progress"></span>
            </div>
            <p x-show="error" x-text="error" role="alert" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700 dark:bg-red-950 dark:text-red-200"></p>
        </section>

        <aside class="space-y-3 self-start rounded-xl border border-zinc-200 bg-white p-4 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
            <flux:heading>{{ __('Result') }}</flux:heading>
            <template x-if="result">
                <div class="space-y-3 text-sm">
                    <div class="rounded-lg p-3" :class="result.reached ? 'bg-emerald-50 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-100' : 'bg-amber-50 text-amber-900 dark:bg-amber-950 dark:text-amber-100'">
                        <p class="font-semibold" x-text="result.reached ? '{{ __('Under the limit') }}' : '{{ __('Could not reach the limit') }}'"></p>
                        <p class="text-xs" x-text="result.reached ? `${format(result.bytes)} of ${format(result.target)} allowed` : `Smallest readable result is ${format(result.bytes)}. Try black & white, a lower sharpness, or split the pages.`"></p>
                    </div>
                    <dl class="space-y-1">
                        <div class="flex justify-between"><dt class="text-zinc-500">{{ __('Before') }}</dt><dd x-text="format(inputBytes)"></dd></div>
                        <div class="flex justify-between"><dt class="text-zinc-500">{{ __('After') }}</dt><dd class="font-semibold" x-text="format(result.bytes)"></dd></div>
                        <div class="flex justify-between"><dt class="text-zinc-500">{{ __('Saved') }}</dt><dd x-text="`${format(result.saved)} (${result.pct}%)`"></dd></div>
                        <div class="flex justify-between"><dt class="text-zinc-500">{{ __('Settings used') }}</dt><dd x-text="`${result.dpi} DPI · JPEG ${result.quality}%${grayscale ? ' · B&W' : ''}`"></dd></div>
                    </dl>
                    <a x-bind:href="result.url" x-bind:download="result.name" data-pdf-compress-download class="block rounded-lg bg-ink px-4 py-2 text-center text-sm font-semibold text-white hover:bg-zinc-800">{{ __('Download compressed PDF') }}</a>
                    <a x-bind:href="result.url" target="_blank" rel="noopener" class="block text-center text-xs text-zinc-500 underline">{{ __('Open preview in a new tab') }}</a>
                </div>
            </template>
            <p x-show="!result" class="text-sm text-zinc-500">{{ __('Pick a PDF, choose the portal limit and press Compress. Pages are re-rendered as images, so text can no longer be selected; use PDF Toolkit if you only need to remove pages.') }}</p>
        </aside>
    </main>
</div>

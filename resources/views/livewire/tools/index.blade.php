<div x-data="{ query: '' }">
    <x-page-header :title="__('Operator Tools')" :subtitle="__('Fast, browser-based utilities for daily counter work. Customer files stay on this device unless a tool explicitly says otherwise.')" />

    <div class="mb-6 max-w-xl">
        <flux:input x-model="query" type="search" icon="magnifying-glass" :label="__('Find a tool')" placeholder="Search photo, PDF, QR, typing..." />
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        <a x-show="'photo print studio passport photos mixed rows'.includes(query.toLowerCase())" href="{{ route('tools.photo-studio') }}" wire:navigate class="group rounded-xl border border-emerald-200 bg-white p-5 transition hover:border-emerald-400 hover:shadow-sm dark:border-emerald-800 dark:bg-zinc-800">
            <div class="mb-4 flex items-start justify-between gap-3">
                <span class="rounded-lg bg-emerald-100 p-2 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300"><flux:icon.camera class="size-6" /></span>
                <span class="rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-medium text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">{{ __('Ready') }}</span>
            </div>
            <flux:heading size="lg">{{ __('Photo Print Studio') }}</flux:heading>
            <flux:text class="mt-1">{{ __('Arrange passport, 2×2 inch and custom photos on exact A4 sheets.') }}</flux:text>
        </a>

        <a x-show="'document id card crop perspective straighten xerox'.includes(query.toLowerCase())" href="{{ route('tools.document-studio') }}" wire:navigate class="group rounded-xl border border-emerald-200 bg-white p-5 transition hover:border-emerald-400 hover:shadow-sm dark:border-emerald-800 dark:bg-zinc-800">
            <div class="mb-4 flex items-start justify-between gap-3">
                <span class="rounded-lg bg-emerald-100 p-2 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300"><flux:icon.identification class="size-6" /></span>
                <span class="rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-medium text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">{{ __('Ready') }}</span>
            </div>
            <flux:heading size="lg">{{ __('Document & ID Card Print') }}</flux:heading>
            <flux:text class="mt-1">{{ __('Correct perspective, enhance and arrange document or ID card copies on A4.') }}</flux:text>
        </a>

        <a x-show="'image toolkit resize compress signature government exam convert jpg png webp crop batch'.includes(query.toLowerCase())" href="{{ route('tools.image-toolkit') }}" wire:navigate class="group rounded-xl border border-emerald-200 bg-white p-5 transition hover:border-emerald-400 hover:shadow-sm dark:border-emerald-800 dark:bg-zinc-800">
            <div class="mb-4 flex items-start justify-between gap-3">
                <span class="rounded-lg bg-emerald-100 p-2 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300"><flux:icon.photo class="size-6" /></span>
                <span class="rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-medium text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">{{ __('Ready') }}</span>
            </div>
            <flux:heading size="lg">{{ __('Image Toolkit') }}</flux:heading>
            <flux:text class="mt-1">{{ __('Resize, compress, convert and prepare photos or signatures for online forms.') }}</flux:text>
        </a>

        <a x-show="'pdf toolkit merge split extract reorder images'.includes(query.toLowerCase())" href="{{ route('tools.pdf-toolkit') }}" wire:navigate class="group rounded-xl border border-emerald-200 bg-white p-5 transition hover:border-emerald-400 hover:shadow-sm dark:border-emerald-800 dark:bg-zinc-800">
            <div class="mb-4 flex items-start justify-between gap-3">
                <span class="rounded-lg bg-emerald-100 p-2 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300"><flux:icon.document-duplicate class="size-6" /></span>
                <span class="rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-medium text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">{{ __('Ready') }}</span>
            </div>
            <flux:heading size="lg">{{ __('PDF Toolkit') }}</flux:heading>
            <flux:text class="mt-1">{{ __('Merge, split, reorder and extract pages or images from PDF files.') }}</flux:text>
        </a>

        <a x-show="'qr barcode studio code128 code39 ean wifi whatsapp vcard upi labels'.includes(query.toLowerCase())" href="{{ route('tools.qr-barcode-studio') }}" wire:navigate class="rounded-xl border border-emerald-200 bg-white p-5 transition hover:border-emerald-400 hover:shadow-sm dark:border-emerald-800 dark:bg-zinc-800">
            <div class="mb-4 flex items-start justify-between gap-3"><span class="rounded-lg bg-emerald-100 p-2 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300"><flux:icon.qr-code class="size-6" /></span><span class="rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-medium text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">{{ __('Ready') }}</span></div>
            <flux:heading size="lg">{{ __('QR & Barcode Studio') }}</flux:heading>
            <flux:text class="mt-1">{{ __('Create QR codes, validated barcodes and exact A4 label sheets.') }}</flux:text>
        </a>

        <a x-show="'print cost calculator margin price quote paper toner'.includes(query.toLowerCase())" href="{{ route('tools.calculator') }}" wire:navigate class="group rounded-xl border border-emerald-200 bg-white p-5 transition hover:border-emerald-400 hover:shadow-sm dark:border-emerald-800 dark:bg-zinc-800">
            <div class="mb-4 flex items-start justify-between gap-3">
                <span class="rounded-lg bg-emerald-100 p-2 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300"><flux:icon.calculator class="size-6" /></span>
                <span class="rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-medium text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">{{ __('Ready') }}</span>
            </div>
            <flux:heading size="lg">{{ __('Print cost calculator') }}</flux:heading>
            <flux:text class="mt-1">{{ __('Work out the cost and margin of a print job before quoting.') }}</flux:text>
        </a>

        <a x-show="'pdf compressor compress reduce size kb upload limit portal grayscale'.includes(query.toLowerCase())" href="{{ route('tools.pdf-compressor') }}" wire:navigate class="group rounded-xl border border-emerald-200 bg-white p-5 transition hover:border-emerald-400 hover:shadow-sm dark:border-emerald-800 dark:bg-zinc-800">
            <div class="mb-4 flex items-start justify-between gap-3">
                <span class="rounded-lg bg-emerald-100 p-2 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300"><flux:icon.arrow-down-on-square-stack class="size-6" /></span>
                <span class="rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-medium text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">{{ __('Ready') }}</span>
            </div>
            <flux:heading size="lg">{{ __('PDF Compressor') }}</flux:heading>
            <flux:text class="mt-1">{{ __('Shrink a scan or form under a portal upload limit (100 KB, 200 KB, 1 MB…) without leaving the browser.') }}</flux:text>
        </a>

        <a x-show="'cash drawer counter closing tally notes coins denomination float'.includes(query.toLowerCase())" href="{{ route('tools.cash-counter') }}" wire:navigate class="group rounded-xl border border-emerald-200 bg-white p-5 transition hover:border-emerald-400 hover:shadow-sm dark:border-emerald-800 dark:bg-zinc-800">
            <div class="mb-4 flex items-start justify-between gap-3">
                <span class="rounded-lg bg-emerald-100 p-2 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300"><flux:icon.banknotes class="size-6" /></span>
                <span class="rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-medium text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">{{ __('Ready') }}</span>
            </div>
            <flux:heading size="lg">{{ __('Cash drawer counter') }}</flux:heading>
            <flux:text class="mt-1">{{ __('Count notes and coins, compare with the day’s cashbook and print a closing slip.') }}</flux:text>
        </a>

        <a x-show="'age date calculator days between dob as on deadline expiry eligibility'.includes(query.toLowerCase())" href="{{ route('tools.date-calculator') }}" wire:navigate class="group rounded-xl border border-emerald-200 bg-white p-5 transition hover:border-emerald-400 hover:shadow-sm dark:border-emerald-800 dark:bg-zinc-800">
            <div class="mb-4 flex items-start justify-between gap-3">
                <span class="rounded-lg bg-emerald-100 p-2 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300"><flux:icon.calendar-days class="size-6" /></span>
                <span class="rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-medium text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">{{ __('Ready') }}</span>
            </div>
            <flux:heading size="lg">{{ __('Age & date calculator') }}</flux:heading>
            <flux:text class="mt-1">{{ __('Age as on a date, days between dates, expiry dates and minimum-age cut-offs for forms.') }}</flux:text>
        </a>

        <a x-show="'rate card prices quote'.includes(query.toLowerCase())" href="{{ route('rate-card') }}" wire:navigate class="group rounded-xl border border-emerald-200 bg-white p-5 transition hover:border-emerald-400 hover:shadow-sm dark:border-emerald-800 dark:bg-zinc-800">
            <div class="mb-4 flex items-start justify-between gap-3">
                <span class="rounded-lg bg-emerald-100 p-2 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300"><flux:icon.currency-rupee class="size-6" /></span>
                <span class="rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-medium text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">{{ __('Ready') }}</span>
            </div>
            <flux:heading size="lg">{{ __('Rate card') }}</flux:heading>
            <flux:text class="mt-1">{{ __('Every service price in one searchable list, with a printable A4 card.') }}</flux:text>
        </a>
    </div>
</div>

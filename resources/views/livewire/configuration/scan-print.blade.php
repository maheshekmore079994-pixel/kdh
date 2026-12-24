<div>
    <x-page-header :title="__('Scan & Print')" :subtitle="__('Customers scan the shop QR, upload a PDF or photo, and pay at the counter or by UPI. You confirm the payment and print.')" :back-href="route('scan-print.index')" :back-label="__('Orders')" />

    <div class="grid gap-6 lg:grid-cols-3">
        <form wire:submit="save" class="space-y-5 lg:col-span-2">
            <x-panel :title="__('Availability')" icon="power">
                <div class="space-y-4">
                    <flux:switch wire:model="enabled" :label="__('Accept customer uploads')" :description="__('When off, the public page says uploads are not available. Orders already received can still be processed.')" />
                    <flux:input wire:model="upiId" :label="__('Shop UPI ID (optional)')" :placeholder="__('shopname@bank')" :description="__('Customers get an “Open UPI app” button with the exact amount. You still verify the money arrived before confirming. Leave blank for cash only.')" />
                </div>
            </x-panel>
            <div class="flex justify-end">
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>

        <div class="space-y-4">
            <x-panel :title="__('Rates per A4 page')" :subtitle="__('Taken live from Services & prices')" icon="currency-rupee">
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between"><dt>{{ __('Black & white printing') }}</dt><dd class="kdh-money font-semibold">{{ $rates['bw'] === null ? __('Not set') : money(number_format($rates['bw'] / 100, 2, '.', '')) }}</dd></div>
                    <div class="flex justify-between"><dt>{{ __('Colour printing') }}</dt><dd class="kdh-money font-semibold">{{ $rates['colour'] === null ? __('Not set') : money(number_format($rates['colour'] / 100, 2, '.', '')) }}</dd></div>
                </dl>
                <p class="mt-3 text-xs text-zinc-500">{{ __('Uses the “Black & white printing” and “Colour printing” services (unit: page) in the Xerox & Printing category.') }}</p>
                <flux:button :href="route('config.catalogue')" size="sm" variant="ghost" icon="clipboard-document-list" class="mt-2" wire:navigate>{{ __('Edit prices') }}</flux:button>
            </x-panel>

            <x-panel :title="__('Server checks')" icon="wrench-screwdriver">
                <ul class="space-y-2 text-sm">
                    <li class="flex items-center gap-2">@if($tools['pdfinfo'])<flux:icon.check-circle class="size-4 text-leaf" />@else<flux:icon.x-circle class="size-4 text-red-500" />@endif {{ __('PDF page counting (pdfinfo)') }}</li>
                    <li class="flex items-center gap-2">@if($tools['pdftoppm'])<flux:icon.check-circle class="size-4 text-leaf" />@else<flux:icon.x-circle class="size-4 text-red-500" />@endif {{ __('PDF preview (pdftoppm)') }}</li>
                </ul>
                @unless($tools['pdfinfo'] && $tools['pdftoppm'])
                    <p class="mt-3 text-xs text-zinc-500">{{ __('Install Poppler on the server (see docs/SCAN_PRINT.md). Without it PDF uploads are rejected; images still work.') }}</p>
                @endunless
            </x-panel>

            <x-panel :title="__('Shop poster')" icon="qr-code">
                <p class="text-sm text-zinc-600 dark:text-zinc-300">{{ __('Print the A4 QR poster and keep it at the counter. The QR points to the permanent public upload page.') }}</p>
                <flux:button :href="route('scan-print.qr')" size="sm" icon="printer" class="mt-3" target="_blank">{{ __('Open QR poster') }}</flux:button>
            </x-panel>
        </div>
    </div>
</div>

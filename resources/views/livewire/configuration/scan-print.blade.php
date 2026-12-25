<div>
    <x-page-header :title="__('Scan & Print')" :subtitle="__('Customers scan the shop QR, upload, pay online on their phone, and you print. Counter payment is an optional extra.')" :back-href="route('scan-print.index')" :back-label="__('Orders')" />

    <div class="grid gap-6 lg:grid-cols-3">
        <form wire:submit="save" class="space-y-5 lg:col-span-2">
            <x-panel :title="__('Availability')" icon="power">
                <div class="space-y-4">
                    <flux:switch wire:model="enabled" :label="__('Accept customer uploads')" :description="__('When off, the public page says uploads are not available. Orders already received can still be processed.')" />
                </div>
            </x-panel>

            <x-panel :title="__('Online payment (Razorpay)')" :subtitle="__('Customers pay by UPI, card, net banking or wallet before printing; the money lands in the shop Razorpay account.')" icon="credit-card">
                <div class="space-y-4">
                    <div class="flex flex-wrap items-center gap-2 text-sm">
                        @if($onlineReady)
                            <flux:badge color="{{ $mode === 'live' ? 'green' : 'amber' }}">{{ $mode === 'live' ? __('Live mode') : __('Test mode · no real money') }}</flux:badge>
                            <flux:badge color="{{ $hasWebhookSecret ? 'green' : 'zinc' }}">{{ $hasWebhookSecret ? __('Webhook secret set') : __('Webhook secret missing') }}</flux:badge>
                        @else
                            <flux:badge color="zinc">{{ __('Not configured · online payment off') }}</flux:badge>
                        @endif
                    </div>
                    <flux:input wire:model="razorpayKeyId" :label="__('Key ID')" placeholder="rzp_test_…" autocomplete="off" :description="__('Razorpay Dashboard → Account & Settings → API Keys. Use the test key pair until the shop account is approved, then paste the live pair here.')" />
                    <flux:input wire:model="razorpayKeySecret" type="password" :label="$hasKeySecret ? __('Key Secret (stored · enter a new one to replace)') : __('Key Secret')" autocomplete="new-password" viewable />
                    <flux:input wire:model="razorpayWebhookSecret" type="password" :label="$hasWebhookSecret ? __('Webhook Secret (stored · enter a new one to replace)') : __('Webhook Secret')" autocomplete="new-password" viewable :description="__('Dashboard → Webhooks → Add: URL below, events payment.captured and order.paid, your own secret.')" />
                    <div class="rounded-lg bg-zinc-50 p-3 text-xs dark:bg-zinc-800">
                        <span class="text-zinc-500">{{ __('Webhook URL') }}</span>
                        <code class="block select-all break-all font-mono">{{ $webhookUrl }}</code>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <flux:button wire:click="testGateway" size="sm" variant="ghost" icon="signal" :disabled="! $onlineReady">{{ __('Test keys') }}</flux:button>
                        @if($onlineReady)<flux:button wire:click="clearGateway" size="sm" variant="ghost" class="text-red-600" wire:confirm="{{ __('Remove the Razorpay keys? Customers will no longer be able to pay online.') }}">{{ __('Remove keys') }}</flux:button>@endif
                    </div>
                </div>
            </x-panel>

            <x-panel :title="__('Pay at the counter (optional)')" :subtitle="__('Only if you want to accept cash or manual UPI for uploads. Off by default: online payment is the normal flow.')" icon="banknotes">
                <div class="space-y-4">
                    <flux:switch wire:model.live="counterPayment" :label="__('Allow “cash at counter” and manual UPI')" :description="__('A billing user must confirm each counter payment before printing.')" />
                    <flux:input wire:model="upiId" :label="__('Shop UPI ID for manual UPI (optional)')" :placeholder="__('shopname@bank')" :disabled="! $counterPayment" :description="__('Customers get an “Open UPI app” button with the exact amount; you verify the money arrived before confirming.')" />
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

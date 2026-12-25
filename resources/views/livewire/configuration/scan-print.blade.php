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

        <div class="space-y-5 lg:col-span-2">
            <x-panel :title="__('Shop printer (automatic printing)')" :subtitle="__('One command installs KDH Desktop on the shop PC: the KDH app in its own window plus automatic printing of paid uploads.')" icon="printer">
                <div class="space-y-5">
                    @if($devices->isEmpty())
                        <p class="text-sm text-zinc-600 dark:text-zinc-300">{{ __('No shop PC is paired yet. Orders are printed manually from the queue until one is.') }}</p>
                    @else
                        <ul class="divide-y divide-zinc-100 dark:divide-zinc-700">
                            @foreach($devices as $device)
                                <li wire:key="device-{{ $device->id }}" class="flex flex-wrap items-center gap-x-4 gap-y-2 py-3">
                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="font-semibold">{{ $device->name }}</span>
                                            @if($device->isRevoked())
                                                <flux:badge size="sm" color="zinc">{{ __('Revoked') }}</flux:badge>
                                            @elseif($device->isOnline())
                                                <flux:badge size="sm" color="green">{{ __('Online') }}</flux:badge>
                                            @else
                                                <flux:badge size="sm" color="red">{{ __('Offline') }}</flux:badge>
                                            @endif
                                            @if(! $device->isRevoked())
                                                <flux:badge size="sm" color="{{ $device->automatic_enabled ? 'green' : 'amber' }}">{{ $device->automatic_enabled ? __('Automatic printing ON') : __('Automatic printing OFF') }}</flux:badge>
                                            @endif
                                        </div>
                                        <div class="mt-1 flex flex-wrap gap-x-3 text-xs text-zinc-500">
                                            <span>{{ __('Printers tested') }}: {{ $device->readyModes() === [] ? __('none yet') : implode(', ', array_map(fn ($m) => $m === 'bw' ? __('Black & white') : __('Colour'), $device->readyModes())) }}</span>
                                            @if($device->last_heartbeat_at)<span>{{ __('Last contact :t', ['t' => $device->last_heartbeat_at->diffForHumans()]) }}</span>@else<span>{{ __('Never connected') }}</span>@endif
                                            @if($device->last_local_state)<span>{{ __('Agent: :s', ['s' => $device->last_local_state]) }}</span>@endif
                                            @if($device->agent_version)<span>v{{ $device->agent_version }}</span>@endif
                                            <span>{{ __('Paired :d', ['d' => $device->enrolled_at->format('d M Y')]) }}</span>
                                            @if($device->isRevoked())<span>{{ __('Revoked: :r', ['r' => $device->revoke_reason]) }}</span>@endif
                                        </div>
                                    </div>
                                    @unless($device->isRevoked())
                                        <flux:button wire:click="toggleAutomatic('{{ $device->id }}')" size="sm" :variant="$device->automatic_enabled ? 'ghost' : 'primary'" icon="{{ $device->automatic_enabled ? 'pause' : 'play' }}">{{ $device->automatic_enabled ? __('Turn off') : __('Turn on automatic printing') }}</flux:button>
                                        <flux:button wire:click="startRevoke('{{ $device->id }}')" size="sm" variant="ghost" class="text-red-600">{{ __('Revoke') }}</flux:button>
                                    @endunless
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    <div class="rounded-xl border border-dashed border-zinc-300 p-4 dark:border-zinc-600">
                        <p class="font-semibold">{{ __('Pair a shop PC') }}</p>
                        <ol class="mt-1 list-decimal space-y-0.5 ps-5 text-sm text-zinc-600 dark:text-zinc-300">
                            <li>{{ __('Give the PC a name and press “Create setup command”. The code works once and expires in :m minutes.', ['m' => config('print-agent.pairing_ttl_minutes')]) }}</li>
                            <li>{{ __('On the shop PC open Windows PowerShell (Start → type PowerShell) as the user who stays logged in, paste the command, press Enter.') }}</li>
                            <li>{{ __('The installer downloads everything, pairs the PC, opens the printer wizard (pick the printer, print the test page, confirm it) and puts a “KDH Desktop” shortcut on the desktop.') }}</li>
                            <li>{{ __('Come back here and press “Turn on automatic printing”.') }}</li>
                        </ol>
                        @if(! $package['available'])
                            <flux:callout variant="warning" icon="exclamation-triangle" class="mt-3"><flux:callout.text>{{ __('The agent package is not deployed on this server yet (resources/print-agent). The setup command will stop at step 2.') }}</flux:callout.text></flux:callout>
                        @endif
                        <div class="mt-3 flex flex-wrap items-end gap-2">
                            <div class="w-56"><flux:input wire:model="newDeviceName" :label="__('PC name')" maxlength="60" /></div>
                            <flux:button wire:click="pairDevice" variant="primary" size="sm" icon="key">{{ __('Create setup command') }}</flux:button>
                        </div>
                        @if($pairingCommand)
                            <div class="mt-3 rounded-lg bg-zinc-900 p-3 text-xs text-zinc-100" x-data="{ copied: false, copy() { navigator.clipboard?.writeText($refs.cmd.textContent).then(() => { this.copied = true; setTimeout(() => this.copied = false, 2000); }); } }">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-zinc-400">{{ __('Paste into Windows PowerShell on the shop PC · valid until :t', ['t' => $pairingExpires]) }}</span>
                                    <button type="button" x-on:click="copy()" class="rounded bg-zinc-700 px-2 py-1 font-semibold hover:bg-zinc-600" x-text="copied ? '{{ __('Copied') }}' : '{{ __('Copy') }}'"></button>
                                </div>
                                <code x-ref="cmd" class="mt-2 block select-all break-all font-mono leading-relaxed">{{ $pairingCommand }}</code>
                            </div>
                            <p class="mt-2 text-xs text-zinc-500">{{ __('The code is shown only now. Issuing another one cancels this one.') }}</p>
                        @endif
                    </div>
                    <p class="text-xs text-zinc-500">{{ __('The agent can only fetch paid, unexpired print files one at a time and report what the Windows print queue said. It can never see customer details, confirm payments or print twice. Revoke a PC you no longer use.') }}</p>
                </div>
            </x-panel>
        </div>
    </div>

    <flux:modal name="revoke-device" class="w-full max-w-md">
        <form wire:submit="confirmRevoke" class="space-y-4">
            <flux:heading size="lg">{{ __('Revoke this shop PC?') }}</flux:heading>
            <flux:text>{{ __('The PC stops printing immediately and its credential is useless. Documents already handed to the printer are not recalled. You can pair the PC again with a new code.') }}</flux:text>
            <flux:textarea wire:model="revokeReason" :label="__('Reason')" rows="2" required :placeholder="__('e.g. PC replaced, credential may have leaked')" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Keep') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="danger">{{ __('Revoke') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>

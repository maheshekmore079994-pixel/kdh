<div x-data="{ printSlip() { document.body.classList.add('cash-slip-printing'); window.print(); } }" x-init="window.addEventListener('afterprint', () => document.body.classList.remove('cash-slip-printing'))">
    <style>
        .cash-slip { display: none; }
        @media print {
            body.cash-slip-printing > :not(.cash-slip) { display: none !important; }
            body.cash-slip-printing .cash-slip { display: block; font-family: 'Segoe UI', Arial, sans-serif; font-size: 12px; color: #111; width: 72mm; margin: 0 auto; }
            .cash-slip table { width: 100%; border-collapse: collapse; }
            .cash-slip td, .cash-slip th { padding: 2px 0; }
            .cash-slip .r { text-align: right; }
            .cash-slip .line { border-top: 1px dashed #333; margin: 6px 0; }
            @page { margin: 6mm; }
        }
    </style>

    <x-page-header :title="__('Cash drawer counter')" :subtitle="__('Count the notes and coins at closing or handover. Nothing is saved; print the slip for the owner.')" :backHref="route('tools.index')" :backLabel="__('Operator Tools')">
        <div class="flex gap-2">
            <flux:button wire:click="clear" variant="ghost" size="sm" icon="arrow-path">{{ __('Clear') }}</flux:button>
            <flux:button x-on:click="printSlip()" variant="primary" size="sm" icon="printer">{{ __('Print slip') }}</flux:button>
        </div>
    </x-page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="rounded-xl border border-zinc-200 bg-white p-5 lg:col-span-2 dark:border-zinc-700 dark:bg-zinc-800">
            <div class="mb-4 grid gap-4 sm:grid-cols-3">
                <flux:input wire:model.live="date" type="date" :label="__('Day')" max="{{ now()->toDateString() }}" />
                <flux:input wire:model.live.debounce.400ms="openingFloat" type="number" step="0.01" min="0" :label="__('Opening float (₹)')" :description="__('Cash kept in the drawer at the start of the day')" />
                <flux:input wire:model.live.debounce.400ms="countedBy" :label="__('Counted by')" maxlength="60" />
            </div>
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-xs uppercase tracking-wide text-zinc-500">
                        <th class="py-2">{{ __('Denomination') }}</th>
                        <th class="py-2 w-40">{{ __('Count') }}</th>
                        <th class="py-2 text-right">{{ __('Amount') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100 dark:divide-zinc-700">
                    @foreach ($rows as $row)
                        <tr wire:key="denom-{{ $row['denomination'] }}">
                            <td class="py-2 font-medium">₹{{ $row['denomination'] }} <span class="text-xs text-zinc-500">{{ $row['denomination'] >= 10 ? __('note') : __('coin') }}</span></td>
                            <td class="py-1">
                                <input type="number" min="0" step="1" inputmode="numeric" wire:model.live.debounce.300ms="counts.{{ $row['denomination'] }}" data-cash-count="{{ $row['denomination'] }}" class="w-32 rounded-lg border border-zinc-300 px-2 py-1.5 text-sm tabular-nums dark:border-zinc-600 dark:bg-zinc-900" @if ($loop->first) autofocus @endif>
                            </td>
                            <td class="py-2 text-right tabular-nums">{{ money($row['amount']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="border-t-2 border-zinc-300 font-semibold dark:border-zinc-600">
                        <td class="py-2">{{ __('Counted cash') }}</td>
                        <td class="py-2 text-xs font-normal text-zinc-500">{{ trans_choice(':count piece|:count pieces', $pieces) }}</td>
                        <td class="py-2 text-right text-base tabular-nums" data-cash-total>{{ money($total) }}</td>
                    </tr>
                </tfoot>
            </table>
        </section>

        <aside class="space-y-4 self-start rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-800">
            <flux:heading size="lg">{{ __('Expected cash') }}</flux:heading>
            @if ($expected)
                <dl class="space-y-1 text-sm">
                    <div class="flex justify-between"><dt class="text-zinc-500">{{ __('Opening float') }}</dt><dd class="tabular-nums">{{ money($expected['opening']) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-zinc-500">{{ __('Cash receipts') }}</dt><dd class="tabular-nums">+ {{ money($expected['receipts']) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-zinc-500">{{ __('Cash expenses') }}</dt><dd class="tabular-nums">− {{ money($expected['expenses']) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-zinc-500">{{ __('Supplier payments in cash') }}</dt><dd class="tabular-nums">− {{ money($expected['supplier_payments']) }}</dd></div>
                    <div class="flex justify-between border-t border-zinc-200 pt-2 font-semibold dark:border-zinc-700"><dt>{{ __('Should be in drawer') }}</dt><dd class="tabular-nums" data-cash-expected>{{ money($expected['expected']) }}</dd></div>
                    <div class="flex justify-between font-semibold {{ bccomp($expected['difference'], '0', 2) === 0 ? 'text-emerald-600' : (bccomp($expected['difference'], '0', 2) > 0 ? 'text-amber-600' : 'text-red-600') }}"><dt>{{ bccomp($expected['difference'], '0', 2) === 0 ? __('Tallies') : (bccomp($expected['difference'], '0', 2) > 0 ? __('Excess') : __('Short')) }}</dt><dd class="tabular-nums" data-cash-difference>{{ money($expected['difference']) }}</dd></div>
                </dl>
                <flux:text class="text-xs text-zinc-500">{{ __('From the cashbook for the chosen day: payments received in cash minus expenses and supplier payments paid in cash. Reversed payments and cancelled records are excluded.') }}</flux:text>
            @else
                <flux:text class="text-sm">{{ __('The comparison with the day’s cashbook is shown to users with the Reports permission. Count the drawer and print the slip for the owner.') }}</flux:text>
            @endif
        </aside>
    </div>

    @teleport('body')
        <div class="cash-slip">
            <div style="text-align:center;font-weight:bold">{{ config('app.name') }}</div>
            <div style="text-align:center">{{ __('Cash drawer count') }}</div>
            <div class="line"></div>
            <div>{{ __('Day') }}: {{ \Carbon\CarbonImmutable::parse($date)->format('d M Y') }}</div>
            <div>{{ __('Printed') }}: {{ now()->format('d M Y, h:i A') }}</div>
            <div>{{ __('Counted by') }}: {{ $countedBy }}</div>
            <div class="line"></div>
            <table>
                @foreach ($rows as $row)
                    @if ($row['count'] > 0)
                        <tr><td>₹{{ $row['denomination'] }} × {{ $row['count'] }}</td><td class="r">{{ money($row['amount']) }}</td></tr>
                    @endif
                @endforeach
                <tr><td><b>{{ __('Counted cash') }}</b></td><td class="r"><b>{{ money($total) }}</b></td></tr>
            </table>
            @if ($expected)
                <div class="line"></div>
                <table>
                    <tr><td>{{ __('Opening float') }}</td><td class="r">{{ money($expected['opening']) }}</td></tr>
                    <tr><td>{{ __('Cash receipts') }}</td><td class="r">{{ money($expected['receipts']) }}</td></tr>
                    <tr><td>{{ __('Cash expenses') }}</td><td class="r">{{ money($expected['expenses']) }}</td></tr>
                    <tr><td>{{ __('Supplier payments (cash)') }}</td><td class="r">{{ money($expected['supplier_payments']) }}</td></tr>
                    <tr><td><b>{{ __('Should be in drawer') }}</b></td><td class="r"><b>{{ money($expected['expected']) }}</b></td></tr>
                    <tr><td><b>{{ __('Difference') }}</b></td><td class="r"><b>{{ money($expected['difference']) }}</b></td></tr>
                </table>
            @endif
            <div class="line"></div>
            <div style="height:30px"></div>
            <div>{{ __('Signature') }}: ______________________</div>
        </div>
    @endteleport
</div>

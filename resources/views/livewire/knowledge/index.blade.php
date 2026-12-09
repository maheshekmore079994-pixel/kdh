<div class="space-y-5">
    <x-page-header :title="__('Service Help')" :subtitle="__('Search official requirements, customer checklists and KDH pricing before starting an application.')">
        @if($canManage)
            <flux:button wire:click="create" icon="plus" variant="primary" size="sm">{{ __('New guide') }}</flux:button>
        @endif
    </x-page-header>

    <div class="grid gap-5 lg:grid-cols-[minmax(18rem,0.9fr)_minmax(0,2fr)]">
        <section class="space-y-3">
            <flux:input
                wire:model.live.debounce.250ms="search"
                icon="magnifying-glass"
                :placeholder="__('Search name, alias, document or keyword…')"
                autocomplete="off"
                autofocus
            />

            <div class="max-h-[72vh] space-y-2 overflow-y-auto pr-1">
                @forelse($guides as $guide)
                    <button
                        type="button"
                        wire:click="selectGuide({{ $guide->id }})"
                        class="w-full rounded-xl border p-3 text-start transition hover:border-[#D4A017] {{ $selectedGuide?->id === $guide->id ? 'border-[#D4A017] bg-amber-50/70 dark:bg-amber-950/15' : 'border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-800' }}"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="font-semibold text-zinc-900 dark:text-white">{{ $guide->title }}</div>
                            @if($canManage && !$guide->is_active)
                                <flux:badge size="sm" color="zinc">{{ __('Unpublished') }}</flux:badge>
                            @endif
                        </div>
                        <div class="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-zinc-500">
                            @if($guide->category)<span>{{ $guide->category }}</span><span>·</span>@endif
                            <span>{{ $guide->state_scope }}</span>
                            <flux:badge size="sm" :color="$guide->verification_status->color()">{{ $guide->verification_status->label() }}</flux:badge>
                        </div>
                        @if($guide->aliases)
                            <div class="mt-2 line-clamp-1 text-xs text-zinc-500">{{ implode(' · ', array_slice($guide->aliases, 0, 4)) }}</div>
                        @endif
                    </button>
                @empty
                    <x-empty-state icon="book-open" :title="__('No matching service guides')" :description="__('Try another common name, document or keyword.')" />
                @endforelse
            </div>
        </section>

        <section>
            @if($selectedGuide)
                @php
                    $checklist = collect($selectedGuide->documents_required ?? [])
                        ->map(fn ($item) => 'Document: '.$item)
                        ->merge(collect($selectedGuide->customer_details_required ?? [])->map(fn ($item) => 'Customer detail: '.$item))
                        ->implode("\n");
                @endphp
                <article class="space-y-5 rounded-2xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-700 dark:bg-zinc-800 sm:p-6">
                    <header class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                        <div>
                            <div class="mb-2 flex flex-wrap gap-2">
                                <flux:badge :color="$selectedGuide->verification_status->color()">{{ $selectedGuide->verification_status->label() }}</flux:badge>
                                <flux:badge color="sky">{{ $selectedGuide->state_scope }}</flux:badge>
                                @if($selectedGuide->category)<flux:badge color="zinc">{{ $selectedGuide->category }}</flux:badge>@endif
                            </div>
                            <h2 class="text-2xl font-bold text-zinc-950 dark:text-white">{{ $selectedGuide->title }}</h2>
                            <p class="mt-2 text-sm leading-6 text-zinc-600 dark:text-zinc-300">{{ $selectedGuide->summary }}</p>
                            <p class="mt-2 text-xs text-zinc-500">
                                {{ __('Last verified: :date', ['date' => $selectedGuide->last_verified_at?->format('d M Y') ?? __('Not yet verified')]) }}
                                @if($selectedGuide->verifier) · {{ $selectedGuide->verifier->name }} @endif
                            </p>
                        </div>

                        <div class="flex shrink-0 flex-wrap gap-2">
                            @if($selectedGuide->firstOfficialUrl())
                                <flux:button :href="$selectedGuide->firstOfficialUrl()" target="_blank" rel="noopener noreferrer" icon="arrow-top-right-on-square" variant="primary" size="sm">
                                    {{ __('Open official portal') }}
                                </flux:button>
                            @endif
                            <div x-data="{ copied: false }">
                                <flux:button
                                    type="button"
                                    size="sm"
                                    icon="clipboard-document"
                                    x-on:click="navigator.clipboard.writeText(@js($checklist)).then(() => { copied = true; setTimeout(() => copied = false, 1800) })"
                                    x-text="copied ? @js(__('Copied')) : @js(__('Copy checklist'))"
                                >{{ __('Copy checklist') }}</flux:button>
                            </div>
                            @if($selectedGuide->service?->is_active)
                                @can('billing')
                                    @if($selectedGuide->service->default_price !== null || $selectedGuide->service->variants->isEmpty())
                                        <flux:button :href="route('pos', ['service' => $selectedGuide->service_id])" wire:navigate icon="banknotes" size="sm">
                                            {{ __('Add to bill') }}
                                        </flux:button>
                                    @else
                                        @foreach($selectedGuide->service->variants as $variant)
                                            <flux:button :href="route('pos', ['service' => $selectedGuide->service_id, 'variant' => $variant->id])" wire:navigate icon="banknotes" size="sm">
                                                {{ __('Add :variant to bill', ['variant' => $variant->name]) }}
                                            </flux:button>
                                        @endforeach
                                    @endif
                                @endcan
                            @endif
                        </div>
                    </header>

                    @if($selectedGuide->verification_status !== \App\Enums\ServiceGuideStatus::Verified)
                        <div class="rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-200">
                            {{ __('This guide needs verification. Confirm important requirements on the official portal before advising the customer.') }}
                        </div>
                    @endif

                    <div class="grid gap-5 md:grid-cols-2">
                        <x-knowledge-list :title="__('Eligibility')" :items="$selectedGuide->eligibility" />
                        <x-knowledge-list :title="__('Documents required')" :items="$selectedGuide->documents_required" />
                        <x-knowledge-list :title="__('Customer details to bring')" :items="$selectedGuide->customer_details_required" />
                        <x-knowledge-list :title="__('Process')" :items="$selectedGuide->process_steps" ordered />
                    </div>

                    <div class="grid gap-4 rounded-xl bg-zinc-50 p-4 dark:bg-zinc-900/60 sm:grid-cols-2">
                        <div>
                            <div class="text-xs font-semibold uppercase tracking-wide text-zinc-500">{{ __('Official fee') }}</div>
                            <div class="mt-1 font-semibold text-zinc-900 dark:text-white">
                                {{ $selectedGuide->official_fee === null ? __('Check official portal') : money($selectedGuide->official_fee) }}
                            </div>
                        </div>
                        <div>
                            <div class="text-xs font-semibold uppercase tracking-wide text-zinc-500">{{ __('KDH service charge') }}</div>
                            @if($selectedGuide->service)
                                <div class="mt-1 font-semibold text-zinc-900 dark:text-white">
                                    {{ $selectedGuide->service->name }}:
                                    @if($selectedGuide->service->default_price !== null)
                                        {{ money($selectedGuide->service->default_price) }}
                                    @elseif($selectedGuide->service->variants->isNotEmpty())
                                        {{ $selectedGuide->service->variants->map(fn ($variant) => $variant->name.' '.money($variant->unit_price))->implode(' · ') }}
                                    @else
                                        {{ __('Set at billing') }}
                                    @endif
                                </div>
                            @else
                                <div class="mt-1 text-sm text-zinc-500">{{ __('Not linked to the KDH rate card') }}</div>
                            @endif
                        </div>
                    </div>

                    @if($selectedGuide->notes)
                        <div>
                            <h3 class="font-semibold text-zinc-900 dark:text-white">{{ __('Important notes') }}</h3>
                            <p class="mt-2 whitespace-pre-line text-sm leading-6 text-zinc-600 dark:text-zinc-300">{{ $selectedGuide->notes }}</p>
                        </div>
                    @endif

                    <div>
                        <h3 class="font-semibold text-zinc-900 dark:text-white">{{ __('Official links and sources') }}</h3>
                        <div class="mt-2 flex flex-wrap gap-2">
                            @foreach($selectedGuide->official_links ?? [] as $link)
                                <flux:button :href="$link['url']" target="_blank" rel="noopener noreferrer" size="sm" variant="ghost" icon="arrow-top-right-on-square">{{ $link['label'] }}</flux:button>
                            @endforeach
                        </div>
                        <ul class="mt-3 space-y-1 text-xs text-zinc-500">
                            @foreach($selectedGuide->source_urls ?? [] as $url)
                                <li class="break-all"><a href="{{ $url }}" target="_blank" rel="noopener noreferrer" class="underline hover:text-zinc-900 dark:hover:text-white">{{ $url }}</a></li>
                            @endforeach
                        </ul>
                    </div>

                    @if($canManage)
                        <footer class="flex flex-wrap gap-2 border-t border-zinc-200 pt-4 dark:border-zinc-700">
                            <flux:button wire:click="edit({{ $selectedGuide->id }})" icon="pencil-square" size="sm">{{ __('Edit') }}</flux:button>
                            <flux:button wire:click="verify({{ $selectedGuide->id }})" icon="shield-check" size="sm">{{ __('Verify now') }}</flux:button>
                            <flux:button wire:click="togglePublished({{ $selectedGuide->id }})" size="sm" :icon="$selectedGuide->is_active ? 'eye-slash' : 'eye'">
                                {{ $selectedGuide->is_active ? __('Unpublish') : __('Publish') }}
                            </flux:button>
                            <flux:button
                                wire:click="delete({{ $selectedGuide->id }})"
                                wire:confirm="{{ __('Delete this unpublished guide?') }}"
                                icon="trash"
                                variant="danger"
                                size="sm"
                            >{{ __('Delete') }}</flux:button>
                        </footer>
                    @endif
                </article>
            @else
                <x-empty-state icon="book-open" :title="__('Select a service guide')" :description="__('Search or choose a guide to see its checklist and official links.')" />
            @endif
        </section>
    </div>

    @if($canManage)
        <flux:modal name="service-guide-form" class="w-full max-w-4xl">
            <form wire:submit="save" class="space-y-5">
                <div>
                    <flux:heading size="lg">{{ $editingId ? __('Edit service guide') : __('New service guide') }}</flux:heading>
                    <flux:text>{{ __('One item per line for lists. Editing verified facts changes the guide to Needs review.') }}</flux:text>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="title" :label="__('Title')" required />
                    <flux:input wire:model="slug" :label="__('Slug (optional)')" />
                    <flux:select wire:model="serviceId" :label="__('Linked KDH service (optional)')">
                        <flux:select.option value="">{{ __('No linked service') }}</flux:select.option>
                        @foreach($services as $service)
                            <flux:select.option :value="$service->id">{{ $service->name }}{{ $service->code ? ' · '.$service->code : '' }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:input wire:model="category" :label="__('Category')" />
                    <flux:input wire:model="stateScope" :label="__('State scope')" required />
                    <flux:input wire:model="officialFee" :label="__('Official fee (₹, blank if unconfirmed)')" type="number" min="0" step="0.01" />
                </div>

                <flux:textarea wire:model="summary" :label="__('Purpose / summary')" rows="3" required />

                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:textarea wire:model="aliasesText" :label="__('Aliases — one per line')" rows="4" />
                    <flux:textarea wire:model="keywordsText" :label="__('Search keywords — one per line')" rows="4" />
                    <flux:textarea wire:model="eligibilityText" :label="__('Eligibility — one item per line')" rows="6" />
                    <flux:textarea wire:model="documentsText" :label="__('Documents required — one item per line')" rows="6" />
                    <flux:textarea wire:model="customerDetailsText" :label="__('Customer details — one item per line')" rows="6" />
                    <flux:textarea wire:model="processStepsText" :label="__('Process steps — one per line')" rows="6" />
                </div>

                <flux:textarea wire:model="officialLinksText" :label="__('Official links')" :description="__('One per line: Label | https://official.gov.in/')" rows="4" required />
                <flux:textarea wire:model="sourceUrlsText" :label="__('Source URLs')" :description="__('One complete official source URL per line.')" rows="4" required />
                <flux:textarea wire:model="notes" :label="__('Important notes / exceptions')" rows="4" />

                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">{{ __('Save guide') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif
</div>

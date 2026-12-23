<div>
    <x-page-header :title="$job ? __('Edit job :n', ['n' => $job->job_number]) : __('New job')" :subtitle="__('Record what was received and when it is promised. Bill it now or later from the job page.')" :back-href="$job ? route('jobs.show', $job) : route('jobs.index')" :back-label="$job ? $job->job_number : __('Jobs')" />

    <form wire:submit="save" class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-5 lg:col-span-2">
            <x-panel :title="__('Who & what')" icon="briefcase">
                <div class="space-y-5">
                    <div>
                        <flux:label>{{ __('Customer') }} <span class="text-red-500">*</span></flux:label>
                        <div class="mt-1"><livewire:customers.picker wire:model="customerId" :required="true" /></div>
                        <flux:error name="customerId" />
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <flux:select wire:model.live="serviceId" :label="__('Service')">
                            <flux:select.option value="">{{ __('— Custom work —') }}</flux:select.option>
                            @foreach($services as $s)
                                <flux:select.option :value="$s->id">{{ $s->category?->name }} › {{ $s->name }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        @if($variants->isNotEmpty())
                            <flux:select wire:model.live="variantId" :label="__('Variant / rate')">
                                <flux:select.option value="">{{ __('Select') }}</flux:select.option>
                                @foreach($variants as $vr)
                                    <flux:select.option :value="$vr->id">{{ $vr->name }} — {{ money($vr->unit_price) }}</flux:select.option>
                                @endforeach
                            </flux:select>
                        @endif
                    </div>

                    <flux:input wire:model="title" :label="__('Job title')" required :placeholder="__('e.g. PAN card application, 50 colour prints')" />
                    <flux:textarea wire:model="description" :label="__('Details')" rows="3" :placeholder="__('Specifications, pages, sizes, what the customer asked for…')" />

                    <div class="grid gap-4 sm:grid-cols-3">
                        <flux:input wire:model.live.debounce.300ms="quantity" type="number" step="any" min="0" :label="__('Quantity')" required />
                        <flux:input wire:model.live.debounce.300ms="unitPrice" type="number" step="0.01" min="0" :label="__('Price per unit (₹)')" required />
                        <div>
                            <flux:label>{{ __('Total') }}</flux:label>
                            <div class="kdh-display kdh-money mt-2 text-2xl">{{ money($total) }}</div>
                        </div>
                    </div>
                </div>
            </x-panel>

            <x-panel :title="__('Documents received')" :subtitle="__('Originals and papers the customer handed over. Tick them off when returned.')" icon="document-check">
                <div class="space-y-3">
                    @if($documents)
                        <ul class="flex flex-wrap gap-2">
                            @foreach($documents as $i => $doc)
                                <li wire:key="doc-{{ $i }}" class="inline-flex items-center gap-1 rounded-full border border-zinc-200 bg-zinc-50 py-1 pe-1 ps-3 text-sm dark:border-zinc-700 dark:bg-zinc-900">
                                    {{ $doc }}
                                    <button type="button" wire:click="removeDocument({{ $i }})" class="grid size-6 place-items-center rounded-full text-zinc-400 hover:bg-zinc-200 hover:text-zinc-700 dark:hover:bg-zinc-700" aria-label="{{ __('Remove') }}"><flux:icon.x-mark class="size-3.5" /></button>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    <div class="flex gap-2">
                        <flux:input wire:model="newDocument" size="sm" :placeholder="__('e.g. Aadhaar card original, 2 passport photos')" wire:keydown.enter.prevent="addDocument" class="flex-1" />
                        <flux:button wire:click="addDocument" size="sm" icon="plus">{{ __('Add') }}</flux:button>
                    </div>
                    @if($suggestedDocuments)
                        <div>
                            <div class="kdh-eyebrow mb-1.5">{{ __('Usually needed for this service') }}</div>
                            <div class="flex flex-wrap gap-1.5">
                                @foreach($suggestedDocuments as $doc)
                                    <button type="button" wire:click="addDocument(@js($doc))" class="rounded-full border border-dashed border-gold-400 px-2.5 py-1 text-xs text-gold-800 hover:bg-gold-50 dark:text-gold-200 dark:hover:bg-gold-900/30">+ {{ $doc }}</button>
                                @endforeach
                            </div>
                        </div>
                    @endif
                    <flux:error name="documents" />
                </div>
            </x-panel>

            <flux:textarea wire:model="notes" :label="__('Internal notes')" rows="2" :description="__('Not printed. Never store passwords, OTPs or PINs.')" />
        </div>

        <div class="space-y-4 self-start">
            <x-panel :title="__('When')" icon="clock">
                <div class="space-y-4">
                    <flux:input wire:model="receivedAt" type="datetime-local" :label="__('Received on')" required />
                    <div>
                        <flux:input wire:model="expectedAt" type="datetime-local" :label="__('Promised by')" />
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            @foreach(['today' => __('Today 6 pm'), 'tomorrow' => __('Tomorrow'), 'two_days' => __('2 days'), 'week' => __('1 week')] as $preset => $label)
                                <button type="button" wire:click="setExpected('{{ $preset }}')" class="rounded-full border border-zinc-200 px-2.5 py-1 text-xs text-zinc-600 hover:border-gold-400 hover:text-zinc-900 dark:border-zinc-700 dark:text-zinc-300">{{ $label }}</button>
                            @endforeach
                        </div>
                        <flux:error name="expectedAt" />
                    </div>
                    <flux:select wire:model="assignedTo" :label="__('Assigned to')">
                        <flux:select.option value="">{{ __('Unassigned') }}</flux:select.option>
                        @foreach($operators as $op)<flux:select.option :value="$op->id">{{ $op->name }}</flux:select.option>@endforeach
                    </flux:select>
                </div>
            </x-panel>
            <flux:button type="submit" variant="primary" class="w-full" icon="check">{{ $job ? __('Save changes') : __('Create job') }}</flux:button>
            @unless($job)
                <p class="text-center text-xs text-zinc-500">{{ __('Next: print the job receipt or send it on WhatsApp from the job page.') }}</p>
            @endunless
        </div>
    </form>
</div>

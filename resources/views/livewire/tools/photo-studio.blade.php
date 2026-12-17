<div x-data="photoPrintStudio" wire:ignore>
    <style x-text="pageRule"></style>
    <style>
        [x-cloak] { display: none !important; }
        .photo-sheet, .photo-sheet * { box-sizing: border-box; }
        .photo-placement { position: absolute; overflow: hidden; background: #f4f4f5; }
        .photo-placement img { display: block; width: 100%; height: 100%; max-width: none; transform-origin: center; }
        .photo-studio-print { display: none; }
        @media print {
            body.photo-studio-printing { display: block !important; margin: 0 !important; padding: 0 !important; min-height: 0 !important; }
            body.photo-studio-printing > :not(.photo-studio-print) { display: none !important; }
            .photo-studio-screen { display: none !important; }
            .photo-studio-print { display: block !important; margin: 0; padding: 0; }
            .photo-print-page { position: relative; overflow: hidden; background: white; break-after: page; page-break-after: always; break-inside: avoid; }
            .photo-print-page:last-child { break-after: auto; page-break-after: auto; }
        }
    </style>

    <div class="photo-studio-screen" x-cloak>
        <x-page-header :title="__('Photo Print Studio')" :subtitle="__('Build exact A4 photo sheets with Auto Pack or independent mixed rows. Photos stay only in this browser tab.')">
            <flux:button :href="route('tools.index')" wire:navigate variant="ghost" icon="arrow-left">{{ __('Back') }}</flux:button>
            <flux:button type="button" x-on:click="resetSheet" variant="ghost" icon="arrow-path">{{ __('Reset') }}</flux:button>
            <flux:button type="button" x-on:click="loadDailySheet()" variant="outline">{{ __('Daily Photo Sheet') }}</flux:button>
            <flux:button type="button" x-on:click="printSheet" x-bind:disabled="printing || layout.errors.length > 0" variant="primary" icon="printer">{{ __('Print') }}</flux:button>
        </x-page-header>

        <div class="mb-3 flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 text-xs text-blue-900 dark:border-blue-900 dark:bg-blue-950 dark:text-blue-100">
            <strong>{{ __('Private by design') }}</strong>
            <span>{{ __('Original photo files stay in this browser tab; no upload or recompression by KDH.') }}</span>
        </div>

        <p class="mb-3 text-xs text-zinc-500 dark:text-zinc-400">{{ __('Daily Photo Sheet: 10 passport, 21 PAN and 24 stamp-size photos on one A4 portrait sheet. Add a photo to fill the sheet or edit the sizes and copies.') }}</p>

        <div class="grid gap-4 xl:grid-cols-[420px_minmax(0,1fr)]">
            <section class="space-y-3">
                <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-800">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <flux:heading size="lg">{{ __('1. Local photos') }}</flux:heading>
                            <flux:text class="text-sm">{{ __('Use full-resolution JPG, PNG or WebP files.') }}</flux:text>
                        </div>
                        <div class="flex gap-2">
                            <label class="inline-flex cursor-pointer items-center rounded-lg bg-zinc-900 px-3 py-2 text-sm font-medium text-white hover:bg-zinc-700 dark:bg-white dark:text-zinc-900">
                                {{ __('Add photos') }}
                                <input data-photo-input type="file" accept="image/jpeg,image/png,image/webp" multiple class="sr-only" x-on:change="addPhotos($event)">
                            </label>
                            <button type="button" class="rounded-lg border border-zinc-300 px-3 py-2 text-sm disabled:opacity-40 dark:border-zinc-600" x-bind:disabled="!photos.length" x-on:click="clearPhotos">{{ __('Clear') }}</button>
                        </div>
                    </div>

                    <div x-show="!photos.length" class="mt-3 rounded-lg border-2 border-dashed border-zinc-300 p-5 text-center text-sm text-zinc-500 dark:border-zinc-600">
                        {{ __('Add one or more customer photos to begin.') }}
                    </div>
                    <p x-show="notice" x-text="notice" class="mt-3 text-sm text-red-600 dark:text-red-400"></p>
                    <div x-show="photos.length" class="mt-3 grid grid-cols-3 gap-2">
                        <template x-for="photoItem in photos" :key="photoItem.id">
                            <div class="overflow-hidden rounded-lg border border-zinc-200 dark:border-zinc-700">
                                <img x-bind:src="photoItem.url" x-bind:alt="photoItem.name" class="h-16 w-full object-contain bg-zinc-100 dark:bg-zinc-900">
                                <div class="space-y-1 p-2 text-xs">
                                    <div class="truncate font-medium" x-text="photoItem.name"></div>
                                    <div class="text-zinc-500" x-text="`${photoItem.width} × ${photoItem.height} px`"></div>
                                    <div class="flex gap-2">
                                        <label class="cursor-pointer text-blue-600 hover:underline">{{ __('Replace') }}<input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" x-on:change="replacePhoto($event, photoItem.id)"></label>
                                        <button type="button" class="text-red-600 hover:underline" x-on:click="removePhoto(photoItem.id)">{{ __('Remove') }}</button>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>

                <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-800">
                    <flux:heading size="lg">{{ __('2. A4 sheet') }}</flux:heading>
                    <div class="mt-3 grid grid-cols-2 gap-3">
                        <label class="text-sm font-medium">{{ __('Orientation') }}
                            <select x-model="orientation" class="mt-1 w-full rounded-lg border-zinc-300 bg-white text-sm dark:border-zinc-600 dark:bg-zinc-900">
                                <option value="portrait">{{ __('Portrait — 210 × 297 mm') }}</option>
                                <option value="landscape">{{ __('Landscape — 297 × 210 mm') }}</option>
                            </select>
                        </label>
                        <label class="text-sm font-medium">{{ __('Outer margin (mm)') }}<input x-model.number="margin" type="number" min="0" step="0.5" class="mt-1 w-full rounded-lg border-zinc-300 dark:border-zinc-600 dark:bg-zinc-900"></label>
                        <label class="text-sm font-medium">{{ __('Horizontal gap (mm)') }}<input x-model.number="horizontalGap" type="number" min="0" step="0.5" class="mt-1 w-full rounded-lg border-zinc-300 dark:border-zinc-600 dark:bg-zinc-900"></label>
                        <label class="text-sm font-medium">{{ __('Vertical gap (mm)') }}<input x-model.number="verticalGap" type="number" min="0" step="0.5" class="mt-1 w-full rounded-lg border-zinc-300 dark:border-zinc-600 dark:bg-zinc-900"></label>
                    </div>
                    <template x-for="warning in layout.warnings" :key="warning"><p class="mt-2 text-sm text-amber-700 dark:text-amber-300" x-text="warning"></p></template>
                </div>

                <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-800">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <flux:heading size="lg">{{ __('3. Layout') }}</flux:heading>
                        <div class="inline-flex rounded-lg bg-zinc-100 p-1 dark:bg-zinc-900">
                            <button type="button" class="rounded-md px-3 py-1.5 text-sm" x-bind:class="mode === 'auto' ? 'bg-white shadow-sm dark:bg-zinc-700' : ''" x-on:click="mode = 'auto'">{{ __('Auto Pack') }}</button>
                            <button type="button" class="rounded-md px-3 py-1.5 text-sm" x-bind:class="mode === 'mixed' ? 'bg-white shadow-sm dark:bg-zinc-700' : ''" x-on:click="mode = 'mixed'">{{ __('Mixed Rows / Custom Sheet') }}</button>
                        </div>
                    </div>

                    <div x-show="mode === 'auto'" class="mt-3 space-y-3">
                        <div class="grid grid-cols-2 gap-2">
                            <label class="col-span-2 text-sm font-medium">{{ __('Photo') }}<select x-model="auto.photoId" class="mt-1 w-full rounded-lg border-zinc-300 dark:border-zinc-600 dark:bg-zinc-900"><option value="">{{ __('Choose photo') }}</option><template x-for="photoItem in photos" :key="photoItem.id"><option x-bind:value="photoItem.id" x-text="photoItem.name"></option></template></select></label>
                            <label class="col-span-2 min-w-0 text-sm font-medium">{{ __('Photo size') }}
                                <select data-photo-size="auto" x-model="auto.preset" x-on:change="applyPreset(auto, $event.target.value)" class="mt-1 w-full min-w-0 rounded-lg border-zinc-300 px-2 py-1.5 text-sm dark:border-zinc-600 dark:bg-zinc-900">
                                    <template x-for="preset in photoPresets" :key="preset.key"><option x-bind:value="preset.key" x-text="preset.label"></option></template>
                                    <option value="custom">{{ __('Custom size') }}</option>
                                </select>
                            </label>
                            <div class="col-span-2 flex flex-wrap items-center justify-between gap-2 text-xs text-zinc-500 dark:text-zinc-400">
                                <span x-text="`${Number(auto.width)} × ${Number(auto.height)} mm`"></span>
                                <button type="button" class="rounded border border-zinc-300 px-2 py-1 dark:border-zinc-600" x-on:click="swapDimensions(auto)">{{ __('Swap width / height') }}</button>
                            </div>
                            <label x-show="auto.preset === 'custom'" class="text-sm font-medium">{{ __('Width (mm)') }}<input x-model.number="auto.width" type="number" min="1" step="0.01" class="mt-1 w-full rounded-lg border-zinc-300 dark:border-zinc-600 dark:bg-zinc-900"></label>
                            <label x-show="auto.preset === 'custom'" class="text-sm font-medium">{{ __('Height (mm)') }}<input x-model.number="auto.height" type="number" min="1" step="0.01" class="mt-1 w-full rounded-lg border-zinc-300 dark:border-zinc-600 dark:bg-zinc-900"></label>
                            <label class="text-sm font-medium">{{ __('Copies') }}<input x-model.number="auto.copies" type="number" min="1" step="1" class="mt-1 w-full rounded-lg border-zinc-300 dark:border-zinc-600 dark:bg-zinc-900"></label>
                            <label class="text-sm font-medium">{{ __('Fit') }}<select x-model="auto.fit" class="mt-1 w-full rounded-lg border-zinc-300 dark:border-zinc-600 dark:bg-zinc-900"><option value="cover">{{ __('Crop to fill') }}</option><option value="contain">{{ __('Contain full photo') }}</option></select></label>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <template x-if="qualityFor(auto)">
                                <span class="ml-auto rounded-full px-2 py-1 text-xs font-medium"
                                      x-bind:class="qualityFor(auto).tone === 'bad' ? 'bg-red-100 text-red-700 dark:bg-red-950 dark:text-red-300' : (qualityFor(auto).tone === 'warn' ? 'bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-300' : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300')"
                                      x-text="`Quality: ${qualityFor(auto).label} · ~${qualityFor(auto).dpi} DPI`"></span>
                            </template>
                        </div>
                        <details class="rounded-lg border border-zinc-200 px-3 py-2 text-sm dark:border-zinc-700">
                            <summary class="cursor-pointer font-medium">{{ __('Adjust crop / position') }}</summary>
                            <div class="mt-3 grid grid-cols-2 gap-3">
                                <label class="text-xs">{{ __('Zoom') }} <span x-text="`${Number(auto.zoom).toFixed(2)}×`"></span><input x-model.number="auto.zoom" type="range" min="1" max="3" step="0.01" class="mt-2 w-full"></label>
                                <label class="text-xs">{{ __('Left / right') }}<input x-model.number="auto.positionX" type="range" min="0" max="100" step="1" class="mt-2 w-full"></label>
                                <label class="text-xs">{{ __('Up / down') }}<input x-model.number="auto.positionY" type="range" min="0" max="100" step="1" class="mt-2 w-full"></label>
                                <div class="flex items-end gap-2"><button type="button" class="rounded border border-zinc-300 px-2 py-1 text-xs dark:border-zinc-600" x-on:click="rotate(auto)">{{ __('Rotate 90°') }}</button><button type="button" class="text-xs text-blue-600" x-on:click="resetCrop(auto)">{{ __('Reset') }}</button></div>
                            </div>
                        </details>
                    </div>

                    <div x-show="mode === 'mixed'" class="mt-3 space-y-3">
                        <p class="text-xs text-zinc-500">{{ __('Each row can use a different photo, size and copy count.') }}</p>
                        <template x-for="(row, index) in rows" :key="row.id">
                            <div class="rounded-xl border border-zinc-200 p-3 dark:border-zinc-700">
                                <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex items-center gap-2"><span class="font-semibold" x-text="`Row ${index + 1}`"></span><template x-if="qualityFor(row)"><span class="rounded-full px-2 py-0.5 text-[11px] font-medium" x-bind:class="qualityFor(row).tone === 'bad' ? 'bg-red-100 text-red-700 dark:bg-red-950 dark:text-red-300' : (qualityFor(row).tone === 'warn' ? 'bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-300' : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300')" x-text="`${qualityFor(row).label} · ${qualityFor(row).dpi} DPI`"></span></template></div>
                                    <div class="flex gap-1">
                                        <button type="button" class="rounded p-1.5 hover:bg-zinc-100 disabled:opacity-30 dark:hover:bg-zinc-700" x-bind:disabled="index === 0" x-on:click="moveRow(index, -1)" title="Move up">↑</button>
                                        <button type="button" class="rounded p-1.5 hover:bg-zinc-100 disabled:opacity-30 dark:hover:bg-zinc-700" x-bind:disabled="index === rows.length - 1" x-on:click="moveRow(index, 1)" title="Move down">↓</button>
                                        <button type="button" class="rounded px-2 py-1 text-xs hover:bg-zinc-100 dark:hover:bg-zinc-700" x-on:click="duplicateRow(index)">{{ __('Duplicate') }}</button>
                                        <button type="button" class="rounded px-2 py-1 text-xs text-red-600 hover:bg-red-50 dark:hover:bg-red-950" x-on:click="deleteRow(index)">{{ __('Delete') }}</button>
                                    </div>
                                </div>
                                <div class="grid grid-cols-2 gap-2">
                                    <label class="col-span-2 text-sm font-medium">{{ __('Photo') }}<select x-model="row.photoId" class="mt-1 w-full rounded-lg border-zinc-300 dark:border-zinc-600 dark:bg-zinc-900"><option value="">{{ __('Choose photo') }}</option><template x-for="photoItem in photos" :key="photoItem.id"><option x-bind:value="photoItem.id" x-text="photoItem.name"></option></template></select></label>
                                    <label class="col-span-2 min-w-0 text-sm font-medium">{{ __('Photo size') }}
                                        <select data-photo-size="row" x-model="row.preset" x-on:change="applyPreset(row, $event.target.value)" class="mt-1 w-full min-w-0 rounded-lg border-zinc-300 px-2 py-1.5 text-sm dark:border-zinc-600 dark:bg-zinc-900">
                                            <template x-for="preset in photoPresets" :key="preset.key"><option x-bind:value="preset.key" x-text="preset.label"></option></template>
                                            <option value="custom">{{ __('Custom size') }}</option>
                                        </select>
                                    </label>
                                    <div class="col-span-2 flex flex-wrap items-center justify-between gap-2 text-xs text-zinc-500 dark:text-zinc-400">
                                        <span x-text="`${Number(row.width)} × ${Number(row.height)} mm`"></span>
                                        <button type="button" class="rounded border border-zinc-300 px-2 py-1 dark:border-zinc-600" x-on:click="swapDimensions(row)">{{ __('Swap width / height') }}</button>
                                    </div>
                                    <label x-show="row.preset === 'custom'" class="text-sm font-medium">{{ __('Width (mm)') }}<input x-model.number="row.width" type="number" min="1" step="0.01" class="mt-1 w-full rounded-lg border-zinc-300 dark:border-zinc-600 dark:bg-zinc-900"></label>
                                    <label x-show="row.preset === 'custom'" class="text-sm font-medium">{{ __('Height (mm)') }}<input x-model.number="row.height" type="number" min="1" step="0.01" class="mt-1 w-full rounded-lg border-zinc-300 dark:border-zinc-600 dark:bg-zinc-900"></label>
                                    <label class="text-sm font-medium">{{ __('Copies') }}<input x-model.number="row.copies" type="number" min="1" step="1" class="mt-1 w-full rounded-lg border-zinc-300 dark:border-zinc-600 dark:bg-zinc-900"></label>
                                </div>
                                <details class="mt-2 rounded-lg border border-zinc-200 px-3 py-2 text-sm dark:border-zinc-700">
                                    <summary class="cursor-pointer text-xs font-medium">{{ __('Advanced: gaps, fit & crop') }}</summary>
                                    <div class="mt-3 grid grid-cols-2 gap-2">
                                        <label class="text-xs">{{ __('Horizontal gap') }}<input x-model="row.horizontalGap" type="number" min="0" step="0.5" placeholder="Default" class="mt-1 w-full rounded-lg border-zinc-300 dark:border-zinc-600 dark:bg-zinc-900"></label>
                                        <label class="text-xs">{{ __('Gap after row') }}<input x-model="row.rowGap" type="number" min="0" step="0.5" placeholder="Default" class="mt-1 w-full rounded-lg border-zinc-300 dark:border-zinc-600 dark:bg-zinc-900"></label>
                                        <label class="text-xs">{{ __('Fit') }}<select x-model="row.fit" class="mt-1 w-full rounded-lg border-zinc-300 dark:border-zinc-600 dark:bg-zinc-900"><option value="cover">{{ __('Crop to fill') }}</option><option value="contain">{{ __('Contain full photo') }}</option></select></label>
                                        <label class="text-xs">{{ __('Zoom') }} <span x-text="`${Number(row.zoom).toFixed(2)}×`"></span><input x-model.number="row.zoom" type="range" min="1" max="3" step="0.01" class="mt-2 w-full"></label>
                                        <label class="text-xs">{{ __('Left / right') }}<input x-model.number="row.positionX" type="range" min="0" max="100" step="1" class="mt-2 w-full"></label>
                                        <label class="text-xs">{{ __('Up / down') }}<input x-model.number="row.positionY" type="range" min="0" max="100" step="1" class="mt-2 w-full"></label>
                                        <div class="col-span-2 flex gap-2"><button type="button" class="rounded border border-zinc-300 px-2 py-1 text-xs dark:border-zinc-600" x-on:click="rotate(row)">{{ __('Rotate 90°') }}</button><button type="button" class="text-xs text-blue-600" x-on:click="resetCrop(row)">{{ __('Reset crop') }}</button></div>
                                    </div>
                                </details>
                            </div>
                        </template>
                        <button type="button" class="w-full rounded-lg border-2 border-dashed border-zinc-300 py-2 text-sm font-medium hover:border-zinc-500 dark:border-zinc-600" x-on:click="addRow">+ {{ __('Add row') }}</button>
                    </div>
                </div>
            </section>

            <section class="min-w-0">
                <div class="sticky top-3 rounded-xl border border-zinc-200 bg-zinc-100 p-3 dark:border-zinc-700 dark:bg-zinc-950">
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                        <div><flux:heading size="lg">{{ __('Live A4 preview') }}</flux:heading><p class="text-sm text-zinc-500"><span x-text="layout.totalCopies"></span> {{ __('copies') }} · <span x-text="layout.pages.length === 1 ? '1 page' : layout.pages.length + ' pages'"></span></p></div>
                        <div class="flex flex-wrap items-center gap-2">
                            <button type="button" x-on:click="fitPreview()" x-bind:aria-pressed="manualPreviewZoom === null" class="rounded border border-zinc-300 px-2 py-1 text-xs dark:border-zinc-600">{{ __('Fit page') }}</button>
                            <label class="flex items-center gap-2 text-xs">{{ __('Preview size') }} <input x-bind:value="previewZoom" x-on:input="manualPreviewZoom = Number($event.target.value)" type="range" min="0.01" max="1" step="0.01" class="w-24 align-middle"><span x-text="Math.round(previewZoom * 100) + '%'"></span></label>
                        </div>
                    </div>
                    <div x-show="layout.errors.length" class="mb-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200">
                        <div class="font-semibold">{{ __('Fix before printing') }}</div>
                        <ul class="mt-1 list-disc pl-5"><template x-for="error in layout.errors" :key="error"><li x-text="error"></li></template></ul>
                    </div>
                    <div x-ref="previewViewport" class="h-[65vh] max-h-[900px] space-y-4 overflow-auto p-2">
                        <template x-for="(page, pageIndex) in layout.pages" :key="pageIndex">
                            <div>
                                <div class="mb-1 text-xs font-medium text-zinc-500" x-text="`A4 page ${pageIndex + 1}`"></div>
                                <div class="mx-auto overflow-hidden bg-white shadow-lg ring-1 ring-zinc-300" x-bind:style="previewFrameStyle">
                                    <div class="photo-sheet relative overflow-hidden bg-white" x-bind:style="paperStyle">
                                        <template x-for="(item, itemIndex) in page.placements" :key="`${item.rowId}-${item.copy}-${itemIndex}`">
                                            <div class="photo-placement ring-1 ring-inset ring-zinc-300" x-bind:style="placementStyle(item)">
                                                <img x-show="photo(item.photoId)" x-bind:src="photo(item.photoId)?.url" x-bind:style="imageStyle(item)" alt="">
                                            </div>
                                        </template>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
                    <div class="mt-3 rounded-lg bg-white p-2.5 text-xs text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">
                        <strong>{{ __('Quality-safe printing:') }}</strong> {{ __('KDH uses the original source; final output resolution depends on the browser and printer driver. Print A4 at 100% / Actual size; do not use Fit to page. 300 DPI or higher is recommended.') }}
                    </div>
                </div>
            </section>
        </div>
    </div>

</div>

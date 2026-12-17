<div x-data="documentStudio" wire:ignore>
    <style x-text="pageRule"></style>
    <style>
        [x-cloak] { display: none !important; }
        .document-sheet, .document-sheet * { box-sizing: border-box; }
        .document-placement { position: absolute; overflow: hidden; background: white; }
        .document-placement img { display: block; width: 100%; height: 100%; max-width: none; object-fit: fill; }
        .document-studio-print { display: none; }
        @media print {
            body.document-studio-printing { display: block !important; margin: 0 !important; padding: 0 !important; min-height: 0 !important; }
            body.document-studio-printing > :not(.document-studio-print) { display: none !important; }
            .document-studio-screen { display: none !important; }
            .document-studio-print { display: block !important; margin: 0; padding: 0; }
            .document-print-page { position: relative; overflow: hidden; background: white; break-after: page; page-break-after: always; break-inside: avoid; }
            .document-print-page:last-child { break-after: auto; page-break-after: auto; }
        }
    </style>

    <div class="document-studio-screen" x-cloak>
        <x-page-header :title="__('Document / ID Card Studio')" :subtitle="__('Perspective-correct, enhance and print document or ID card images. All image processing stays in this browser tab.')">
            <flux:button :href="route('tools.index')" wire:navigate variant="ghost" icon="arrow-left">{{ __('Back') }}</flux:button>
            <flux:button data-document-reset-all type="button" x-on:click="resetAll" variant="ghost" icon="arrow-path">{{ __('Reset / clear') }}</flux:button>
            <flux:button data-document-print type="button" x-on:click="printSheet" x-bind:disabled="printing || layout.errors.length > 0" variant="primary" icon="printer">{{ __('Print / Save PDF') }}</flux:button>
        </x-page-header>

        <div class="mb-4 rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 text-xs text-blue-900 dark:border-blue-900 dark:bg-blue-950 dark:text-blue-100">
            <strong>{{ __('Private by design:') }}</strong> {{ __('JPG, PNG and WebP files are processed only in browser memory. Nothing is uploaded, stored, logged, sent to an external service or kept after this tab closes.') }}
        </div>
        <p x-show="notice" x-text="notice" class="mb-3 rounded-lg bg-amber-50 p-2 text-sm text-amber-800 dark:bg-amber-950 dark:text-amber-200"></p>

        <div class="grid gap-4 2xl:grid-cols-[minmax(0,760px)_minmax(420px,1fr)]">
            <section class="space-y-4">
                <template x-for="sideItem in sides" :key="sideItem.key">
                    <article class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-800" x-bind:data-document-side="sideItem.key">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <flux:heading size="lg"><span x-text="sideItem.label"></span> {{ __('side') }}</flux:heading>
                                <p class="text-xs text-zinc-500" x-text="sideItem.fileName || 'No image selected — one side alone is supported.'"></p>
                            </div>
                            <div class="flex gap-2">
                                <label class="cursor-pointer rounded-lg bg-zinc-900 px-3 py-2 text-sm font-medium text-white dark:bg-white dark:text-zinc-900">
                                    <span x-text="sideItem.loaded ? 'Replace' : 'Select image'"></span>
                                    <input data-document-input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" x-on:change="loadSide($event, sideItem.key)">
                                </label>
                                <button data-document-clear type="button" class="rounded-lg border border-zinc-300 px-3 py-2 text-sm disabled:opacity-40 dark:border-zinc-600" x-bind:disabled="!sideItem.loaded" x-on:click="clearSide(sideItem)">{{ __('Clear') }}</button>
                            </div>
                        </div>

                        <p data-document-error x-show="sideItem.error" x-text="sideItem.error" class="mt-3 rounded bg-red-50 p-2 text-sm text-red-700 dark:bg-red-950 dark:text-red-200"></p>

                        <div data-document-editor x-show="sideItem.loaded" class="mt-3 space-y-3">
                            <div>
                                <div class="mb-1 flex items-center justify-between gap-2 text-xs text-zinc-500"><span>{{ __('Drag corners 1–4 around the document edge') }}</span><span data-document-dimensions x-text="`${sideItem.sourceWidth} × ${sideItem.sourceHeight} px`"></span></div>
                                <canvas x-bind:data-crop-canvas="sideItem.key" class="block max-h-[430px] w-full touch-none rounded-lg bg-zinc-950 object-contain"
                                        x-on:pointerdown="startCornerDrag($event, sideItem)" x-on:pointermove="moveCorner($event, sideItem)"
                                        x-on:pointerup="endCornerDrag($event)" x-on:pointercancel="endCornerDrag($event)"></canvas>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <button data-document-rotate type="button" class="rounded border border-zinc-300 px-2 py-1 text-xs dark:border-zinc-600" x-on:click="rotateSide(sideItem)">{{ __('Rotate image 90°') }}</button>
                                <button data-document-reset-crop type="button" class="rounded border border-zinc-300 px-2 py-1 text-xs dark:border-zinc-600" x-on:click="resetCrop(sideItem)">{{ __('Reset corners') }}</button>
                                <span x-show="sideItem.busy" class="self-center text-xs text-blue-600">{{ __('Updating corrected preview…') }}</span>
                            </div>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div><div class="mb-1 text-xs font-medium">{{ __('Before — corrected crop, original appearance') }}</div><img x-show="sideItem.beforeUrl" x-bind:src="sideItem.beforeUrl" alt="" class="h-36 w-full rounded border border-zinc-200 bg-zinc-100 object-contain dark:border-zinc-700 dark:bg-zinc-900"></div>
                                <div><div class="mb-1 text-xs font-medium">{{ __('After — corrected crop and final appearance') }}</div><img x-show="sideItem.previewUrl" x-bind:src="sideItem.previewUrl" alt="" class="h-36 w-full rounded border border-zinc-200 bg-zinc-100 object-contain dark:border-zinc-700 dark:bg-zinc-900"></div>
                            </div>

                            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                                <label class="col-span-2 text-xs font-medium">{{ __('Output appearance') }}
                                    <select x-model="sideItem.mode" x-on:change="queuePreview(sideItem)" class="mt-1 w-full rounded-lg border-zinc-300 text-sm dark:border-zinc-600 dark:bg-zinc-900">
                                        <option value="color">{{ __('Original color') }}</option>
                                        <option value="grayscale">{{ __('Grayscale') }}</option>
                                        <option value="xerox">{{ __('High-contrast Xerox') }}</option>
                                    </select>
                                </label>
                                <label class="text-xs">{{ __('Brightness') }} <span x-text="sideItem.brightness"></span><input data-document-brightness x-model.number="sideItem.brightness" x-on:input="queuePreview(sideItem)" type="range" min="-100" max="100" step="1" class="mt-2 w-full"></label>
                                <label class="text-xs">{{ __('Contrast') }} <span x-text="sideItem.contrast"></span><input x-model.number="sideItem.contrast" x-on:input="queuePreview(sideItem)" type="range" min="-100" max="100" step="1" class="mt-2 w-full"></label>
                                <label class="col-span-2 text-xs">{{ __('Manual straighten') }} <span x-text="`${sideItem.straighten}°`"></span><input x-model.number="sideItem.straighten" x-on:input="queuePreview(sideItem)" type="range" min="-10" max="10" step="0.1" class="mt-2 w-full"></label>
                                <div class="col-span-2 flex items-end justify-between gap-2"><button data-document-reset-appearance type="button" class="text-xs text-blue-600" x-on:click="resetEnhancements(sideItem)">{{ __('Reset appearance') }}</button><template x-if="quality(sideItem)"><span class="rounded-full px-2 py-1 text-xs font-medium" x-bind:class="quality(sideItem).low ? 'bg-red-100 text-red-700 dark:bg-red-950 dark:text-red-300' : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300'" x-text="quality(sideItem).label"></span></template></div>
                            </div>
                            <p class="text-xs text-zinc-500">{{ __('Enhancement changes pixels only for legibility. KDH never edits identity fields, faces, signatures, QR codes or official content.') }}</p>
                        </div>
                    </article>
                </template>

                <article class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-800">
                    <flux:heading size="lg">{{ __('A4 layout') }}</flux:heading>
                    <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <label class="col-span-2 text-sm font-medium">{{ __('Layout') }}<select x-model="layoutMode" class="mt-1 w-full rounded-lg border-zinc-300 dark:border-zinc-600 dark:bg-zinc-900"><option value="pair">{{ __('Front + back paired') }}</option><option value="front">{{ __('Front only') }}</option><option value="back">{{ __('Back only') }}</option></select></label>
                        <label class="text-sm font-medium">{{ __('Orientation') }}<select x-model="orientation" x-on:change="fitPreview(); if (preset === 'general') applyGeneralAspect()" class="mt-1 w-full rounded-lg border-zinc-300 dark:border-zinc-600 dark:bg-zinc-900"><option value="portrait">{{ __('Portrait — 210 × 297 mm') }}</option><option value="landscape">{{ __('Landscape — 297 × 210 mm') }}</option></select></label>
                        <label class="text-sm font-medium">{{ __('Copies / pairs') }}<input x-model.number="copies" type="number" min="1" step="1" class="mt-1 w-full rounded-lg border-zinc-300 dark:border-zinc-600 dark:bg-zinc-900"></label>
                        <label class="col-span-2 text-sm font-medium">{{ __('Physical size preset') }}<select x-model="preset" x-on:change="applyPreset($event.target.value)" class="mt-1 w-full rounded-lg border-zinc-300 dark:border-zinc-600 dark:bg-zinc-900"><option value="id1">{{ __('Nominal ID-1 card — 85.6 × 54 mm') }}</option><option value="general">{{ __('General document — preserve crop aspect ratio') }}</option><option value="custom">{{ __('Custom dimensions') }}</option></select><span class="mt-1 block text-xs font-normal text-zinc-500">{{ __('ID-1 is a physical card standard; not every government document uses this size.') }}</span></label>
                        <label class="text-sm font-medium">{{ __('Width (mm)') }}<input x-model.number="width" x-on:change="widthChanged" type="number" min="1" step="0.01" class="mt-1 w-full rounded-lg border-zinc-300 dark:border-zinc-600 dark:bg-zinc-900"></label>
                        <label class="text-sm font-medium">{{ __('Height (mm)') }}<input x-model.number="height" x-on:change="heightChanged" type="number" min="1" step="0.01" class="mt-1 w-full rounded-lg border-zinc-300 dark:border-zinc-600 dark:bg-zinc-900"></label>
                        <label class="text-sm font-medium">{{ __('Outer margin (mm)') }}<input x-model.number="margin" type="number" min="0" step="0.5" class="mt-1 w-full rounded-lg border-zinc-300 dark:border-zinc-600 dark:bg-zinc-900"></label>
                        <label class="text-sm font-medium">{{ __('Horizontal spacing') }}<input x-model.number="horizontalGap" type="number" min="0" step="0.5" class="mt-1 w-full rounded-lg border-zinc-300 dark:border-zinc-600 dark:bg-zinc-900"></label>
                        <label class="text-sm font-medium">{{ __('Vertical spacing') }}<input x-model.number="verticalGap" type="number" min="0" step="0.5" class="mt-1 w-full rounded-lg border-zinc-300 dark:border-zinc-600 dark:bg-zinc-900"></label>
                    </div>
                    <template x-for="warning in layout.warnings" :key="warning"><p class="mt-2 text-sm text-amber-700 dark:text-amber-300" x-text="warning"></p></template>
                </article>
            </section>

            <section class="min-w-0">
                <div class="sticky top-3 rounded-xl border border-zinc-200 bg-zinc-100 p-3 dark:border-zinc-700 dark:bg-zinc-950">
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                        <div><flux:heading size="lg">{{ __('Live A4 preview') }}</flux:heading><p data-document-layout-summary class="text-sm text-zinc-500"><span x-text="layout.totalItems"></span> {{ __('printed sides') }} · <span x-text="layout.pages.length === 1 ? '1 page' : layout.pages.length + ' pages'"></span></p></div>
                        <div class="flex items-center gap-2"><button type="button" x-on:click="fitPreview" class="rounded border border-zinc-300 px-2 py-1 text-xs dark:border-zinc-600">{{ __('Fit page') }}</button><label class="flex items-center gap-1 text-xs"><input x-bind:value="previewZoom" x-on:input="manualPreviewZoom = Number($event.target.value)" type="range" min="0.05" max="1" step="0.01" class="w-24"><span x-text="Math.round(previewZoom * 100) + '%'"></span></label></div>
                    </div>
                    <div data-document-layout-errors x-show="layout.errors.length" class="mb-3 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200"><div class="font-semibold">{{ __('Fix before printing') }}</div><ul class="mt-1 list-disc pl-5"><template x-for="error in layout.errors" :key="error"><li x-text="error"></li></template></ul></div>
                    <div x-ref="previewViewport" class="h-[72vh] max-h-[920px] space-y-4 overflow-auto p-2">
                        <template x-for="(page, pageIndex) in layout.pages" :key="pageIndex"><div data-document-preview-page><div class="mb-1 text-xs text-zinc-500" x-text="`A4 page ${pageIndex + 1}`"></div><div class="mx-auto overflow-hidden bg-white shadow ring-1 ring-zinc-300" x-bind:style="previewFrameStyle"><div class="document-sheet relative overflow-hidden bg-white" x-bind:style="paperStyle"><template x-for="(item, itemIndex) in page.placements" :key="`${item.side}-${item.copy}-${itemIndex}`"><div data-document-preview-placement class="document-placement ring-1 ring-inset ring-zinc-300" x-bind:style="placementStyle(item)"><img x-bind:src="side(item.side)?.previewUrl" alt=""></div></template></div></div></div></template>
                    </div>
                    <div class="mt-3 rounded-lg bg-white p-2.5 text-xs text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300"><strong>{{ __('Print settings:') }}</strong> {{ __('A4, 100% / Actual size, margins None, headers and footers Off. Never use Fit to page. Preview zoom does not change physical output. Print quality targets 300 DPI only when the source crop supports it.') }}</div>
                </div>
            </section>
        </div>
    </div>
</div>

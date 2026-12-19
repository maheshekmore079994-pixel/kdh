<div x-data="documentStudio" wire:ignore>
    <style x-text="pageRule"></style>
    <style>
        [x-cloak] { display: none !important; }
        .document-sheet, .document-sheet * { box-sizing: border-box; }
        .document-placement { position: absolute; overflow: hidden; background: white; }
        .document-placement img { display: block; width: 100%; height: 100%; max-width: none; object-fit: contain; }
        .document-studio-print { display: none; }
        .document-crop-surface { background-color: #111827; background-image: radial-gradient(circle at 1px 1px, rgb(255 255 255 / .09) 1px, transparent 0); background-size: 18px 18px; }
        .document-crop-image { position: absolute; display: block; max-width: none; box-shadow: 0 12px 44px rgb(0 0 0 / .35); }
        .document-crop-overlay { position: absolute; inset: 0; width: 100%; height: 100%; touch-action: none; }
        @media (min-width: 1024px) {
            .document-studio-screen { height: 100dvh; min-height: 640px; overflow: hidden; }
            .document-studio-workspace { min-height: 0; grid-template-columns: 232px minmax(340px, 1fr) 258px; }
        }
        @media (min-width: 1280px) {
            .document-studio-workspace { grid-template-columns: 260px minmax(420px, 1fr) 286px; }
        }
        @media print {
            body.document-studio-printing { display: block !important; margin: 0 !important; padding: 0 !important; min-height: 0 !important; }
            body.document-studio-printing > :not(.document-studio-print) { display: none !important; }
            .document-studio-screen { display: none !important; }
            .document-studio-print { display: block !important; margin: 0; padding: 0; }
            .document-print-page { position: relative; overflow: hidden; background: white; break-after: page; page-break-after: always; break-inside: avoid; }
            .document-print-page:last-child { break-after: auto; page-break-after: auto; }
        }
    </style>

    <div class="document-studio-screen flex flex-col gap-2 p-2 sm:p-3" x-cloak>
        <header class="flex shrink-0 flex-wrap items-center justify-between gap-2 rounded-xl border border-zinc-200 bg-white px-3 py-2 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
            <div class="flex min-w-0 items-center gap-3">
                <flux:button :href="route('tools.index')" wire:navigate variant="ghost" icon="arrow-left">{{ __('Back to Operator Tools') }}</flux:button>
                <span class="hidden h-7 w-px bg-zinc-200 dark:bg-zinc-700 sm:block"></span>
                <div class="min-w-0">
                    <div class="flex items-center gap-2">
                        <flux:heading size="lg">{{ __('Document & ID Card Print') }}</flux:heading>
                        <span class="hidden rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-semibold text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200 sm:inline">{{ __('Private · browser only') }}</span>
                    </div>
                    <p class="hidden text-[11px] text-zinc-500 md:block">{{ __('Prepare, correct and print at exact physical size.') }}</p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <span data-document-layout-summary class="rounded-lg border border-zinc-200 px-2.5 py-1.5 text-xs text-zinc-600 dark:border-zinc-700 dark:text-zinc-300"><strong x-text="layout.totalItems"></strong> {{ __('sides') }} · <span x-text="layout.pages.length === 1 ? '1 page' : layout.pages.length + ' pages'"></span></span>
            </div>
        </header>

        <div class="flex min-h-7 shrink-0 flex-wrap items-center gap-x-2 gap-y-1 rounded-lg border border-blue-200 bg-blue-50 px-3 py-1 text-[11px] text-blue-900 dark:border-blue-900 dark:bg-blue-950/60 dark:text-blue-100">
            <svg class="h-4 w-4 shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M10 1.944A11.954 11.954 0 0 1 3 4.5V9c0 5.076 3.438 8.287 7 9.056C13.562 17.287 17 14.076 17 9V4.5a11.954 11.954 0 0 1-7-2.556ZM8.707 11.707l4-4-1.414-1.414L8 9.586 6.707 8.293 5.293 9.707l2 2a1 1 0 0 0 1.414 0Z" clip-rule="evenodd"/></svg>
            <span>{{ __('Customer images never leave this tab. Nothing is uploaded, stored, logged or sent to an external service.') }}</span>
            <span data-document-notice x-show="notice" x-text="notice" role="status" class="min-w-0 basis-full whitespace-normal break-words font-medium text-amber-700 dark:text-amber-300 sm:ml-auto sm:basis-auto"></span>
        </div>

        <main class="document-studio-workspace grid min-h-0 flex-1 gap-2">
            <section data-document-editor-panel class="flex min-h-[520px] min-w-0 flex-col overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-900 lg:min-h-0">
                <div class="border-b border-zinc-200 p-2.5 dark:border-zinc-700">
                    <div class="mb-2 flex items-center justify-between gap-2">
                        <div><div class="text-sm font-semibold">{{ __('Document sides') }}</div><div class="text-[11px] text-zinc-500">{{ __('Select one side to edit. The other side keeps its work.') }}</div></div>
                        <button type="button" x-on:click="swapSides" x-bind:disabled="!sides.every(side => side.loaded)" class="rounded-lg border border-zinc-300 px-2.5 py-1.5 text-xs font-medium disabled:cursor-not-allowed disabled:opacity-40 dark:border-zinc-600">{{ __('⇄ Swap sides') }}</button>
                    </div>
                    <div class="grid grid-cols-2 gap-2 lg:grid-cols-1">
                        <template x-for="sideItem in sides" :key="sideItem.key">
                            <article x-bind:data-document-side="sideItem.key" x-on:click="selectSide(sideItem.key)" x-on:dragover.prevent x-on:drop.prevent="loadDropped($event, sideItem.key)" class="group relative flex min-w-0 cursor-pointer items-center gap-2 rounded-xl border p-2 transition" x-bind:class="activeSideKey === sideItem.key ? 'border-blue-500 bg-blue-50 ring-1 ring-blue-500 dark:bg-blue-950/40' : 'border-zinc-200 hover:border-zinc-400 dark:border-zinc-700'">
                                <div class="flex h-12 w-16 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-zinc-100 dark:bg-zinc-800">
                                    <img x-show="sideItem.previewUrl" x-bind:src="sideItem.previewUrl" alt="" class="h-full w-full object-contain">
                                    <svg x-show="!sideItem.previewUrl" class="h-6 w-6 text-zinc-400" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 16V4m0 0L7.5 8.5M12 4l4.5 4.5M5 13v5a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-5"/></svg>
                                </div>
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center gap-1.5"><span class="text-sm font-semibold" x-text="sideItem.label"></span><span x-show="sideItem.loaded" class="h-2 w-2 rounded-full bg-emerald-500"></span></div>
                                    <div class="truncate text-[11px] text-zinc-500" x-text="sideItem.fileName || 'Drop or select image'"></div>
                                    <div data-document-dimensions class="text-[10px] text-zinc-400" x-text="sideItem.loaded ? `${sideItem.sourceWidth} × ${sideItem.sourceHeight} px` : 'JPG, PNG or WebP'"></div>
                                    <div x-show="sideItem.loaded" class="mt-1 flex flex-wrap gap-1.5">
                                        <label class="cursor-pointer rounded-md border border-zinc-300 bg-white px-2 py-1 text-[10px] font-semibold text-blue-700 hover:bg-blue-50 dark:border-zinc-600 dark:bg-zinc-800 dark:text-blue-300 dark:hover:bg-zinc-700" x-on:click.stop>{{ __('Replace image') }}<input data-document-input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" x-on:change="loadSide($event, sideItem.key)"></label>
                                        <button data-document-clear type="button" x-on:click.stop="clearSide(sideItem)" class="rounded-md border border-red-200 bg-white px-2 py-1 text-[10px] font-semibold text-red-700 hover:bg-red-50 dark:border-red-900 dark:bg-zinc-800 dark:text-red-300 dark:hover:bg-zinc-700">{{ __('Remove') }}</button>
                                    </div>
                                </div>
                                <label class="absolute inset-0 cursor-pointer" x-show="!sideItem.loaded" x-on:click.stop><span class="sr-only" x-text="`Select ${sideItem.label} image`"></span><input data-document-input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" x-on:change="loadSide($event, sideItem.key)"></label>
                                <p data-document-error x-show="sideItem.error" x-text="sideItem.error" class="absolute inset-x-1.5 top-full z-10 mt-1 rounded-md bg-red-600 px-2 py-1 text-[11px] text-white shadow-lg"></p>
                            </article>
                        </template>
                    </div>
                </div>

                <div data-document-editor-scroll class="flex min-h-0 flex-1 flex-col overflow-y-auto overscroll-contain p-2.5">
                    <div x-show="!activeSide.loaded" class="flex min-h-0 flex-1 flex-col items-center justify-center rounded-xl border border-dashed border-zinc-300 bg-zinc-50 p-6 text-center dark:border-zinc-700 dark:bg-zinc-950/50">
                        <div class="mb-2 rounded-full bg-blue-100 p-3 text-blue-700 dark:bg-blue-950 dark:text-blue-300">▣</div>
                        <div class="font-semibold" x-text="`Add the ${activeSide.label.toLowerCase()} image`"></div>
                        <p class="mt-1 max-w-sm text-xs text-zinc-500">{{ __('Use a clear, uncropped photo when possible. The initial crop always includes the whole image.') }}</p>
                        <label class="mt-3 cursor-pointer rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-500">{{ __('Select image') }}<input data-document-input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" x-on:change="loadSide($event, activeSideKey)"></label>
                    </div>

                    <div data-document-editor x-show="activeSide.loaded" class="flex min-h-[360px] flex-1 flex-col lg:min-h-0">
                        <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                            <div class="flex rounded-lg bg-zinc-100 p-0.5 text-xs dark:bg-zinc-800"><button type="button" x-on:click="comparisonMode = 'after'" class="rounded-md px-2.5 py-1.5 font-medium" x-bind:class="comparisonMode === 'after' ? 'bg-white shadow dark:bg-zinc-700' : 'text-zinc-500'">{{ __('Corrected') }}</button><button type="button" x-on:click="comparisonMode = 'before'" class="rounded-md px-2.5 py-1.5 font-medium" x-bind:class="comparisonMode === 'before' ? 'bg-white shadow dark:bg-zinc-700' : 'text-zinc-500'">{{ __('Original tone') }}</button></div>
                            <div class="flex min-w-0 flex-wrap items-center justify-end gap-2">
                                <template x-if="quality(activeSide)"><span data-document-quality role="status" class="max-w-full whitespace-normal rounded-full px-2 py-1 text-right text-[11px] font-semibold" x-bind:title="quality(activeSide).details" x-bind:class="quality(activeSide).low ? 'bg-red-100 text-red-700 dark:bg-red-950 dark:text-red-300' : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300'" x-text="quality(activeSide).label"></span></template>
                                <button data-document-undo-crop type="button" x-show="activeSide.undoCorners" x-on:click="undoCrop(activeSide)" class="rounded-lg border border-zinc-300 px-2.5 py-1.5 text-xs font-medium dark:border-zinc-600">{{ __('Undo crop') }}</button>
                                <button data-document-open-crop type="button" x-on:click="openCrop(activeSide)" class="rounded-lg bg-blue-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-blue-500">{{ __('Adjust crop') }}</button>
                            </div>
                        </div>
                        <div class="relative h-28 shrink-0 overflow-hidden rounded-xl bg-zinc-100 dark:bg-zinc-950"><img x-show="activeSide.previewUrl" x-bind:src="comparisonMode === 'before' ? activeSide.beforeUrl : activeSide.previewUrl" alt="" class="h-full w-full object-contain p-2"><div x-show="activeSide.busy" class="absolute inset-0 flex items-center justify-center bg-white/65 text-sm font-medium backdrop-blur-sm dark:bg-zinc-950/65"><span class="mr-2 h-4 w-4 animate-spin rounded-full border-2 border-blue-600 border-r-transparent"></span>{{ __('Updating preview…') }}</div></div>

                        <div data-document-adjustments class="mt-2 shrink-0 rounded-xl border border-zinc-200 bg-zinc-50 p-2.5 dark:border-zinc-700 dark:bg-zinc-800/50">
                            <div class="grid grid-cols-1 items-end gap-2">
                                <label class="text-[11px] font-semibold text-zinc-600 dark:text-zinc-300">{{ __('Appearance') }}<select x-model="activeSide.mode" x-on:change="queuePreview(activeSide)" class="mt-1 w-full rounded-lg border-zinc-300 py-1.5 text-xs dark:border-zinc-600 dark:bg-zinc-900"><option value="color">{{ __('Original color') }}</option><option value="grayscale">{{ __('Grayscale') }}</option><option value="xerox">{{ __('High-contrast Xerox') }}</option></select></label>
                                <label class="text-[11px] text-zinc-600 dark:text-zinc-300"><span class="flex justify-between"><b>{{ __('Brightness') }}</b><span x-text="activeSide.brightness"></span></span><input data-document-brightness x-model.number="activeSide.brightness" x-on:input="queuePreview(activeSide)" type="range" min="-100" max="100" step="1" class="mt-2 w-full"></label>
                                <label class="text-[11px] text-zinc-600 dark:text-zinc-300"><span class="flex justify-between"><b>{{ __('Contrast') }}</b><span x-text="activeSide.contrast"></span></span><input x-model.number="activeSide.contrast" x-on:input="queuePreview(activeSide)" type="range" min="-100" max="100" step="1" class="mt-2 w-full"></label>
                            </div>
                            <div class="mt-2 flex items-center gap-3"><label class="min-w-0 flex-1 text-[11px] text-zinc-600 dark:text-zinc-300"><span class="flex justify-between"><b>{{ __('Straighten') }}</b><span x-text="`${activeSide.straighten}°`"></span></span><input x-model.number="activeSide.straighten" x-on:input="queuePreview(activeSide)" type="range" min="-10" max="10" step="0.1" class="mt-1 w-full"></label><button data-document-reset-appearance type="button" x-on:click="resetEnhancements(activeSide)" class="shrink-0 rounded-lg border border-zinc-300 px-2.5 py-1.5 text-xs dark:border-zinc-600">{{ __('Reset tune') }}</button></div>
                        </div>
                    </div>
                </div>
            </section>

            <section data-document-canvas-panel class="flex min-h-[620px] min-w-0 flex-col overflow-hidden rounded-xl border border-zinc-200 bg-zinc-100 shadow-sm dark:border-zinc-700 dark:bg-zinc-950 lg:min-h-0">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-zinc-200 bg-white px-3 py-2 dark:border-zinc-700 dark:bg-zinc-900">
                    <div><div class="text-sm font-semibold">{{ __('A4 print preview') }}</div><div class="text-[11px] text-zinc-500"><span x-text="orientation === 'portrait' ? 'Portrait · 210 × 297 mm' : 'Landscape · 297 × 210 mm'"></span> · <span x-text="layout.totalItems + ' printed sides'"></span></div></div>
                    <div class="flex items-center gap-1.5"><button type="button" x-on:click="changePage(-1)" x-bind:disabled="currentPage === 0" class="rounded-md border border-zinc-300 px-2 py-1 text-xs disabled:opacity-30 dark:border-zinc-600">←</button><span class="min-w-16 text-center text-[11px]" x-text="layout.pages.length ? `Page ${Math.min(currentPage + 1, layout.pages.length)} / ${layout.pages.length}` : 'No page'"></span><button type="button" x-on:click="changePage(1)" x-bind:disabled="currentPage >= layout.pages.length - 1" class="rounded-md border border-zinc-300 px-2 py-1 text-xs disabled:opacity-30 dark:border-zinc-600">→</button><button type="button" x-on:click="fitPreview" class="rounded-md border border-zinc-300 px-2 py-1 text-xs dark:border-zinc-600">{{ __('Fit') }}</button><label class="flex items-center gap-1 text-[10px]"><input x-bind:value="previewZoom" x-on:input="manualPreviewZoom = Number($event.target.value)" type="range" min="0.05" max="1" step="0.01" class="w-16"><span x-text="Math.round(previewZoom * 100) + '%'"></span></label></div>
                </div>
                <div data-document-layout-errors x-show="layout.errors.length" class="mx-3 mt-2 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200"><template x-for="error in layout.errors" :key="error"><div x-text="error"></div></template></div>
                <div data-document-layout-warnings x-show="layout.warnings.length" class="mx-3 mt-2 whitespace-normal break-words rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-200"><template x-for="warning in layout.warnings" :key="warning"><div x-text="warning"></div></template></div>
                <div x-ref="previewViewport" class="flex min-h-[300px] flex-1 items-start justify-center overflow-auto p-3"><template x-if="previewPage"><div data-document-preview-page><div class="mx-auto overflow-hidden bg-white shadow-xl ring-1 ring-zinc-300" x-bind:style="previewFrameStyle"><div class="document-sheet relative overflow-hidden bg-white" x-bind:style="paperStyle"><template x-for="(item, itemIndex) in previewPage.placements" :key="`${item.side}-${item.copy}-${itemIndex}`"><div data-document-preview-placement class="document-placement ring-1 ring-inset ring-zinc-300" x-bind:style="placementStyle(item)"><img x-bind:src="side(item.side)?.previewUrl" alt=""></div></template></div></div></div></template><div x-show="!previewPage" class="m-auto max-w-xs text-center text-sm text-zinc-500"><div class="mb-2 text-3xl">▧</div>{{ __('Add a front or back image to build the sheet.') }}</div></div>
            </section>

            <aside data-document-print-settings class="flex min-h-[520px] min-w-0 flex-col overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-900 lg:min-h-0">
                <div class="border-b border-zinc-200 px-3 py-2 dark:border-zinc-700"><div class="text-sm font-semibold">{{ __('Print settings') }}</div><div class="text-[11px] text-zinc-500">{{ __('Choose output size and sheet arrangement.') }}</div></div>
                <div class="min-h-0 flex-1 overflow-y-auto p-3">
                    <div class="text-[11px] font-semibold">{{ __('Output mode') }}</div>
                    <div class="mt-1 grid grid-cols-3 rounded-lg bg-zinc-100 p-0.5 text-[10px] dark:bg-zinc-800">
                        <button data-document-mode="id1" type="button" x-on:click="applyPreset('id1'); currentPage = 0" class="rounded-md px-1 py-2 font-semibold" x-bind:class="preset === 'id1' ? 'bg-white text-blue-700 shadow dark:bg-zinc-700 dark:text-blue-300' : 'text-zinc-500'">{{ __('ID Card') }}</button>
                        <button data-document-mode="general" type="button" x-on:click="applyPreset('general'); currentPage = 0" class="rounded-md px-1 py-2 font-semibold" x-bind:class="preset === 'general' ? 'bg-white text-blue-700 shadow dark:bg-zinc-700 dark:text-blue-300' : 'text-zinc-500'">{{ __('Full Page') }}</button>
                        <button data-document-mode="custom" type="button" x-on:click="applyPreset('custom'); currentPage = 0" class="rounded-md px-1 py-2 font-semibold" x-bind:class="preset === 'custom' ? 'bg-white text-blue-700 shadow dark:bg-zinc-700 dark:text-blue-300' : 'text-zinc-500'">{{ __('Custom') }}</button>
                    </div>
                    <select data-document-preset x-model="preset" x-on:change="applyPreset($event.target.value); currentPage = 0" class="sr-only" aria-label="{{ __('Output size') }}"><option value="id1">{{ __('ID-1 · 85.6×54') }}</option><option value="general">{{ __('Fit document') }}</option><option value="custom">{{ __('Custom') }}</option></select>

                    <div class="mt-3 grid grid-cols-1 gap-3">
                        <label class="text-[11px] font-semibold">{{ __('Paper') }}<select data-document-paper x-model="orientation" x-on:change="fitPreview(); currentPage = 0; syncPresetAspect(activeSide)" class="mt-1 w-full rounded-lg border-zinc-300 py-1.5 text-xs dark:border-zinc-600 dark:bg-zinc-900"><option value="portrait">{{ __('A4 portrait') }}</option><option value="landscape">{{ __('A4 landscape') }}</option></select></label>
                        <div class="text-[11px] font-semibold">{{ __('Arrangement') }}<div class="mt-1 flex rounded-lg bg-zinc-100 p-0.5 dark:bg-zinc-800"><button data-arrangement-side-by-side type="button" x-on:click="arrangement = 'side-by-side'; currentPage = 0" class="flex-1 rounded-md px-1 py-2 text-[10px]" x-bind:class="arrangement === 'side-by-side' ? 'bg-white shadow dark:bg-zinc-700' : ''">{{ __('Side by side') }}</button><button data-arrangement-stacked type="button" x-on:click="arrangement = 'stacked'; currentPage = 0" class="flex-1 rounded-md px-1 py-2 text-[10px]" x-bind:class="arrangement === 'stacked' ? 'bg-white shadow dark:bg-zinc-700' : ''">{{ __('Stacked') }}</button></div></div>
                        <div class="text-[11px] font-semibold">{{ __('Copies / pairs') }}<div class="mt-1 flex h-9 items-center rounded-lg border border-zinc-300 dark:border-zinc-600"><button type="button" x-on:click="changeCopies(-1)" class="h-full px-3 text-base">−</button><input data-document-copies x-model.number="copies" x-on:change="currentPage = 0" type="number" min="1" step="1" class="min-w-0 flex-1 border-0 bg-transparent p-0 text-center text-xs focus:ring-0"><button type="button" x-on:click="changeCopies(1)" class="h-full px-3 text-base">+</button></div></div>
                    </div>
                    <details class="mt-3 rounded-lg border border-zinc-200 px-2.5 py-2 dark:border-zinc-700">
                        <summary class="cursor-pointer text-[11px] font-semibold text-zinc-600 dark:text-zinc-300">{{ __('Advanced size, margins and spacing') }}</summary>
                        <div class="mt-2 grid grid-cols-2 gap-2">
                            <label class="text-[10px]">{{ __('Layout') }}<select x-model="layoutMode" x-on:change="currentPage = 0" class="mt-1 w-full rounded border-zinc-300 py-1 text-xs dark:border-zinc-600 dark:bg-zinc-900"><option value="pair">{{ __('Pair') }}</option><option value="front">{{ __('Front only') }}</option><option value="back">{{ __('Back only') }}</option></select></label>
                            <label class="text-[10px]">{{ __('Width mm') }}<input x-model.number="width" x-on:change="widthChanged; currentPage = 0" type="number" min="1" step="0.01" class="mt-1 w-full rounded border-zinc-300 py-1 text-xs dark:border-zinc-600 dark:bg-zinc-900"></label>
                            <label class="text-[10px]">{{ __('Height mm') }}<input x-model.number="height" x-on:change="heightChanged; currentPage = 0" type="number" min="1" step="0.01" class="mt-1 w-full rounded border-zinc-300 py-1 text-xs dark:border-zinc-600 dark:bg-zinc-900"></label>
                            <label class="text-[10px]">{{ __('Margin') }}<input x-model.number="margin" x-on:change="currentPage = 0" type="number" min="0" step="0.5" class="mt-1 w-full rounded border-zinc-300 py-1 text-xs dark:border-zinc-600 dark:bg-zinc-900"></label>
                            <label class="text-[10px]">{{ __('H gap') }}<input x-model.number="horizontalGap" x-on:change="currentPage = 0" type="number" min="0" step="0.5" class="mt-1 w-full rounded border-zinc-300 py-1 text-xs dark:border-zinc-600 dark:bg-zinc-900"></label>
                            <label class="text-[10px]">{{ __('V gap') }}<input x-model.number="verticalGap" x-on:change="currentPage = 0" type="number" min="0" step="0.5" class="mt-1 w-full rounded border-zinc-300 py-1 text-xs dark:border-zinc-600 dark:bg-zinc-900"></label>
                        </div>
                        <label class="mt-2 flex items-start gap-2 text-[10px] text-zinc-600 dark:text-zinc-300"><input data-document-lock-aspect x-model="lockAspect" x-on:change="if (lockAspect) syncPresetAspect(activeSide); currentPage = 0" type="checkbox" class="mt-0.5 rounded border-zinc-300" x-bind:disabled="preset === 'id1'"><span>{{ __('Keep the selected image ratio when editing custom or document dimensions.') }}</span></label>
                    </details>
                    <p data-document-fit-note class="mt-1.5 whitespace-normal text-[10px] leading-4 text-zinc-500">{{ __('Images keep their crop ratio and are contained without stretching; white space can appear when the image and selected size differ. Print A4 at 100% / Actual size, margins None, headers and footers Off.') }}</p>
                </div>
            </aside>
        </main>

        <footer data-document-output-toolbar class="flex shrink-0 flex-wrap items-center justify-between gap-2 rounded-xl border border-zinc-200 bg-white px-3 py-2 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
            <div class="min-w-0"><div class="text-xs font-semibold">{{ __('Ready for output') }}</div><div class="truncate text-[10px] text-zinc-500"><span x-text="layout.totalItems"></span> {{ __('sides on') }} <span x-text="layout.pages.length"></span> {{ __('A4 page(s)') }} · {{ __('Use 100% / Actual size') }}</div></div>
            <div class="flex items-center gap-2">
                <flux:button data-document-reset-all type="button" x-on:click="resetAll" variant="ghost" icon="arrow-path">{{ __('Reset all') }}</flux:button>
                <flux:button data-document-print type="button" x-on:click="printSheet" x-bind:disabled="!canPrint" variant="primary" icon="printer">{{ __('Print / Save PDF') }}</flux:button>
            </div>
        </footer>

        <div x-show="cropOpen" x-transition.opacity class="fixed inset-0 z-[100] bg-zinc-950/85 p-2 backdrop-blur-sm sm:p-4" role="dialog" aria-modal="true" aria-labelledby="document-crop-title" x-on:keydown.window="cropKeydown($event)">
            <div x-ref="cropDialog" tabindex="-1" class="mx-auto flex h-full max-w-[1600px] flex-col overflow-hidden rounded-2xl border border-white/10 bg-zinc-100 shadow-2xl outline-none dark:bg-zinc-900">
                <header class="shrink-0 border-b border-zinc-200 bg-white px-3 py-2 dark:border-zinc-700 dark:bg-zinc-900">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="min-w-0"><div id="document-crop-title" class="text-base font-semibold">{{ __('Adjust') }} <span x-text="cropSide()?.label.toLowerCase()"></span> {{ __('crop') }}</div><div class="text-[11px] text-zinc-500">{{ __('Auto detect only suggests corners. Nothing changes until you apply the crop.') }}</div></div>
                        <div data-crop-toolbar class="flex flex-wrap items-center justify-end gap-1.5">
                            <button data-crop-auto-detect type="button" x-on:click="autoDetectCrop(false)" x-bind:disabled="cropDetectBusy" class="rounded-lg bg-blue-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-blue-500 disabled:opacity-50"><span x-show="!cropDetectBusy">{{ __('Auto detect') }}</span><span x-show="cropDetectBusy">{{ __('Detecting…') }}</span></button>
                            <button data-crop-whole-image type="button" x-on:click="useWholeImage" class="rounded-lg border border-zinc-300 px-2.5 py-1.5 text-xs dark:border-zinc-600">{{ __('Whole image') }}</button>
                            <button data-crop-rotate-left type="button" x-on:click="rotateCrop(-1)" aria-label="{{ __('Rotate left') }}" title="{{ __('Rotate left') }}" class="rounded-lg border border-zinc-300 px-2.5 py-1.5 text-xs dark:border-zinc-600">↶</button>
                            <button data-crop-rotate-right type="button" x-on:click="rotateCrop(1)" aria-label="{{ __('Rotate right') }}" title="{{ __('Rotate right') }}" class="rounded-lg border border-zinc-300 px-2.5 py-1.5 text-xs dark:border-zinc-600">↷</button>
                            <span class="mx-0.5 h-5 w-px bg-zinc-300 dark:bg-zinc-700"></span>
                            <button type="button" x-on:click="cropTool = 'crop'" class="rounded-lg px-2.5 py-1.5 text-xs font-semibold" x-bind:class="cropTool === 'crop' ? 'bg-zinc-800 text-white dark:bg-zinc-100 dark:text-zinc-900' : 'border border-zinc-300 dark:border-zinc-600'">{{ __('Adjust') }}</button>
                            <button data-crop-pan type="button" x-on:click="cropTool = 'pan'" class="rounded-lg px-2.5 py-1.5 text-xs font-semibold" x-bind:class="cropTool === 'pan' ? 'bg-zinc-800 text-white dark:bg-zinc-100 dark:text-zinc-900' : 'border border-zinc-300 dark:border-zinc-600'">{{ __('Pan') }}</button>
                            <button type="button" x-on:click="fitCrop" class="rounded-lg border border-zinc-300 px-2.5 py-1.5 text-xs dark:border-zinc-600">{{ __('Fit') }}</button>
                            <button type="button" x-on:click="setCropZoom(cropZoom - .25)" aria-label="{{ __('Zoom out') }}" class="rounded-lg border border-zinc-300 px-2 py-1.5 text-xs dark:border-zinc-600">−</button>
                            <label class="flex items-center gap-1 text-[11px]"><input data-crop-zoom x-bind:value="cropZoom" x-on:input="setCropZoom($event.target.value)" type="range" min="0.5" max="4" step="0.05" class="w-20"><span class="w-9 text-right" x-text="Math.round(cropZoom * 100) + '%'"></span></label>
                            <button type="button" x-on:click="setCropZoom(cropZoom + .25)" aria-label="{{ __('Zoom in') }}" class="rounded-lg border border-zinc-300 px-2 py-1.5 text-xs dark:border-zinc-600">+</button>
                        </div>
                    </div>
                </header>

                <div class="flex min-h-0 flex-1 flex-col gap-2 p-2 sm:p-3">
                    <div class="flex min-h-6 flex-wrap items-center gap-2 text-xs"><span data-crop-detection-status x-text="cropDetectionMessage" role="status" class="rounded-full px-2.5 py-1 font-medium" x-bind:class="cropDetectionStatus === 'suggested' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200' : cropDetectionStatus === 'checking' ? 'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-200' : 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200'"></span><span x-show="cropError" x-text="cropError" class="font-medium text-red-600 dark:text-red-300"></span></div>
                    <div x-ref="cropViewport" data-crop-viewport class="document-crop-surface relative min-h-0 flex-1 overflow-hidden rounded-xl ring-1 ring-black/20"><canvas data-crop-image class="document-crop-image" x-bind:style="cropImageStyle"></canvas><svg data-crop-overlay class="document-crop-overlay" x-bind:viewBox="`0 0 ${cropViewportWidth} ${cropViewportHeight}`" preserveAspectRatio="none" x-on:pointerdown="cropPointerDown($event)" x-on:pointermove="cropPointerMove($event)" x-on:pointerup="cropPointerUp($event)" x-on:pointercancel="cropPointerUp($event)"><path x-bind:d="cropShadePath" fill="rgba(0,0,0,.58)" fill-rule="evenodd"></path><polygon x-bind:points="cropPolygonPoints" fill="rgba(37,99,235,.06)" stroke="#60a5fa" stroke-width="2" vector-effect="non-scaling-stroke"></polygon><g><line x-bind:x1="cropEdgeHandles[0]?.start.x" x-bind:y1="cropEdgeHandles[0]?.start.y" x-bind:x2="cropEdgeHandles[0]?.end.x" x-bind:y2="cropEdgeHandles[0]?.end.y" stroke="transparent" stroke-width="20"></line><rect x-bind:x="cropEdgeHandles[0]?.mid.x - 10" x-bind:y="cropEdgeHandles[0]?.mid.y - 3" width="20" height="6" rx="3" fill="#f8fafc" stroke="#2563eb" stroke-width="1.5" x-bind:transform="`rotate(${cropEdgeHandles[0]?.angle} ${cropEdgeHandles[0]?.mid.x} ${cropEdgeHandles[0]?.mid.y})`"></rect></g><g><line x-bind:x1="cropEdgeHandles[1]?.start.x" x-bind:y1="cropEdgeHandles[1]?.start.y" x-bind:x2="cropEdgeHandles[1]?.end.x" x-bind:y2="cropEdgeHandles[1]?.end.y" stroke="transparent" stroke-width="20"></line><rect x-bind:x="cropEdgeHandles[1]?.mid.x - 10" x-bind:y="cropEdgeHandles[1]?.mid.y - 3" width="20" height="6" rx="3" fill="#f8fafc" stroke="#2563eb" stroke-width="1.5" x-bind:transform="`rotate(${cropEdgeHandles[1]?.angle} ${cropEdgeHandles[1]?.mid.x} ${cropEdgeHandles[1]?.mid.y})`"></rect></g><g><line x-bind:x1="cropEdgeHandles[2]?.start.x" x-bind:y1="cropEdgeHandles[2]?.start.y" x-bind:x2="cropEdgeHandles[2]?.end.x" x-bind:y2="cropEdgeHandles[2]?.end.y" stroke="transparent" stroke-width="20"></line><rect x-bind:x="cropEdgeHandles[2]?.mid.x - 10" x-bind:y="cropEdgeHandles[2]?.mid.y - 3" width="20" height="6" rx="3" fill="#f8fafc" stroke="#2563eb" stroke-width="1.5" x-bind:transform="`rotate(${cropEdgeHandles[2]?.angle} ${cropEdgeHandles[2]?.mid.x} ${cropEdgeHandles[2]?.mid.y})`"></rect></g><g><line x-bind:x1="cropEdgeHandles[3]?.start.x" x-bind:y1="cropEdgeHandles[3]?.start.y" x-bind:x2="cropEdgeHandles[3]?.end.x" x-bind:y2="cropEdgeHandles[3]?.end.y" stroke="transparent" stroke-width="20"></line><rect x-bind:x="cropEdgeHandles[3]?.mid.x - 10" x-bind:y="cropEdgeHandles[3]?.mid.y - 3" width="20" height="6" rx="3" fill="#f8fafc" stroke="#2563eb" stroke-width="1.5" x-bind:transform="`rotate(${cropEdgeHandles[3]?.angle} ${cropEdgeHandles[3]?.mid.x} ${cropEdgeHandles[3]?.mid.y})`"></rect></g><g><circle x-bind:cx="cropScreenCorners[0]?.x" x-bind:cy="cropScreenCorners[0]?.y" r="8" fill="#fff" stroke="#2563eb" stroke-width="3" vector-effect="non-scaling-stroke"></circle><text x-bind:x="cropScreenCorners[0]?.x" x-bind:y="cropScreenCorners[0]?.y + 3" text-anchor="middle" class="select-none fill-zinc-900 text-[8px] font-bold">1</text></g><g><circle x-bind:cx="cropScreenCorners[1]?.x" x-bind:cy="cropScreenCorners[1]?.y" r="8" fill="#fff" stroke="#2563eb" stroke-width="3" vector-effect="non-scaling-stroke"></circle><text x-bind:x="cropScreenCorners[1]?.x" x-bind:y="cropScreenCorners[1]?.y + 3" text-anchor="middle" class="select-none fill-zinc-900 text-[8px] font-bold">2</text></g><g><circle x-bind:cx="cropScreenCorners[2]?.x" x-bind:cy="cropScreenCorners[2]?.y" r="8" fill="#fff" stroke="#2563eb" stroke-width="3" vector-effect="non-scaling-stroke"></circle><text x-bind:x="cropScreenCorners[2]?.x" x-bind:y="cropScreenCorners[2]?.y + 3" text-anchor="middle" class="select-none fill-zinc-900 text-[8px] font-bold">3</text></g><g><circle x-bind:cx="cropScreenCorners[3]?.x" x-bind:cy="cropScreenCorners[3]?.y" r="8" fill="#fff" stroke="#2563eb" stroke-width="3" vector-effect="non-scaling-stroke"></circle><text x-bind:x="cropScreenCorners[3]?.x" x-bind:y="cropScreenCorners[3]?.y + 3" text-anchor="middle" class="select-none fill-zinc-900 text-[8px] font-bold">4</text></g></svg><div class="pointer-events-none absolute bottom-2 left-2 rounded-md bg-black/70 px-2 py-1 text-[10px] text-white"><span x-text="`${cropWidth} × ${cropHeight} px`"></span> · <span x-text="cropTool === 'pan' ? 'Pan the image' : 'Drag corners, edges or inside the frame'"></span></div></div>
                </div>

                <footer data-crop-footer class="relative flex shrink-0 items-center justify-between gap-3 border-t border-zinc-200 bg-white px-3 py-2 dark:border-zinc-700 dark:bg-zinc-900">
                    <div class="flex min-w-0 items-center gap-2 text-[11px] text-zinc-500"><details data-crop-help class="group"><summary class="cursor-pointer select-none font-semibold text-zinc-700 dark:text-zinc-200">{{ __('How to adjust') }}</summary><div class="absolute bottom-full left-3 mb-2 w-72 rounded-xl border border-zinc-200 bg-white p-3 text-xs leading-5 text-zinc-600 shadow-xl dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-300"><p>{{ __('Drag a numbered corner to the exact document corner. Drag a small edge bar to straighten one side. Drag inside the frame to move it.') }}</p><p class="mt-1">{{ __('Arrow keys nudge; Shift moves 10 px. Use Pan only after zooming. Cancel keeps the saved crop unchanged.') }}</p></div></details><span class="hidden sm:inline">{{ __('Check all four corners · Enter applies · Esc cancels') }}</span></div>
                    <div class="flex shrink-0 gap-2"><button data-crop-cancel type="button" x-on:click="cancelCrop" class="rounded-lg border border-zinc-300 px-4 py-2 text-sm font-semibold dark:border-zinc-600">{{ __('Cancel') }}</button><button data-crop-apply type="button" x-on:click="applyCrop" x-bind:disabled="!cropValidation.valid || cropDetectBusy" class="rounded-lg bg-blue-600 px-5 py-2 text-sm font-semibold text-white disabled:opacity-40">{{ __('Apply crop') }}</button></div>
                </footer>
            </div>
        </div>
    </div>
</div>

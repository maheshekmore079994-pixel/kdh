<div x-data="imageToolkit" wire:ignore>
    <style>
        [x-cloak] { display: none !important; }
        .image-toolkit-editor { background-color: #18181b; background-image: radial-gradient(circle at 1px 1px, rgb(255 255 255 / .08) 1px, transparent 0); background-size: 18px 18px; }
        .image-toolkit-crop { position: absolute; cursor: move; touch-action: none; border: 2px solid #60a5fa; background: rgb(37 99 235 / .08); box-shadow: 0 0 0 9999px rgb(0 0 0 / .48); }
        .image-toolkit-handle { position: absolute; width: 16px; height: 16px; border: 2px solid #2563eb; border-radius: 9999px; background: white; touch-action: none; }
        @media (min-width: 1024px) {
            .image-toolkit-screen { height: 100dvh; min-height: 640px; overflow: hidden; }
            .image-toolkit-workspace { min-height: 0; grid-template-columns: 248px minmax(360px, 1fr) 286px; }
        }
        @media (min-width: 1280px) {
            .image-toolkit-workspace { grid-template-columns: 270px minmax(440px, 1fr) 310px; }
        }
    </style>

    <div class="image-toolkit-screen flex flex-col gap-2 p-2 sm:p-3" x-cloak>
        <header class="flex shrink-0 flex-wrap items-center justify-between gap-2 rounded-xl border border-zinc-200 bg-white px-3 py-2 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
            <div class="flex min-w-0 items-center gap-3">
                <flux:button :href="route('tools.index')" wire:navigate variant="ghost" icon="arrow-left">{{ __('Back to Operator Tools') }}</flux:button>
                <span class="hidden h-7 w-px bg-zinc-200 dark:bg-zinc-700 sm:block"></span>
                <div><div class="flex items-center gap-2"><flux:heading size="lg">{{ __('Image Toolkit') }}</flux:heading><span class="hidden rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-semibold text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200 sm:inline">{{ __('Private · browser only') }}</span></div><p class="hidden text-[11px] text-zinc-500 md:block">{{ __('Prepare application photos, signatures and web images without uploading them.') }}</p></div>
            </div>
            <div data-image-batch-summary class="rounded-lg border border-zinc-200 px-2.5 py-1.5 text-xs text-zinc-600 dark:border-zinc-700 dark:text-zinc-300" x-text="batchSummary"></div>
        </header>

        <div class="flex min-h-7 shrink-0 flex-wrap items-center gap-x-2 gap-y-1 rounded-lg border border-blue-200 bg-blue-50 px-3 py-1 text-[11px] text-blue-900 dark:border-blue-900 dark:bg-blue-950/60 dark:text-blue-100">
            <span aria-hidden="true">🛡</span><strong>{{ __('Customer images stay in this tab.') }}</strong><span>{{ __('Nothing is uploaded, stored, logged or sent to an external service.') }}</span>
            <span data-image-notice x-show="notice" x-text="notice" role="alert" class="basis-full whitespace-normal font-semibold text-red-700 dark:text-red-300 sm:ml-auto sm:basis-auto"></span>
        </div>

        <main class="image-toolkit-workspace grid min-h-0 flex-1 gap-2">
            <section data-image-files-panel class="flex min-h-[420px] min-w-0 flex-col overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-900 lg:min-h-0">
                <div class="border-b border-zinc-200 p-3 dark:border-zinc-700">
                    <div class="flex items-center justify-between gap-2"><div><div class="text-sm font-semibold">{{ __('Images') }}</div><div class="text-[11px] text-zinc-500">{{ __('Up to 20 JPG, PNG or WebP files') }}</div></div><button data-image-clear-all type="button" x-on:click="clearAll" x-bind:disabled="!items.length" class="text-xs font-semibold text-red-600 disabled:opacity-30">{{ __('Clear all') }}</button></div>
                    <label class="mt-2 flex cursor-pointer items-center justify-center rounded-lg bg-blue-600 px-3 py-2 text-sm font-semibold text-white hover:bg-blue-500">{{ __('Add images') }}<input data-image-input type="file" accept="image/jpeg,image/png,image/webp" multiple class="sr-only" x-on:change="addFiles($event)"></label>
                </div>
                <div data-image-list class="min-h-0 flex-1 space-y-2 overflow-y-auto p-2">
                    <div x-show="!items.length" class="flex h-full min-h-48 flex-col items-center justify-center rounded-lg border border-dashed border-zinc-300 p-4 text-center text-xs text-zinc-500 dark:border-zinc-700"><span class="mb-2 text-3xl">▧</span>{{ __('Add a photo, signature or scan to begin.') }}</div>
                    <template x-for="item in items" :key="item.id">
                        <article data-image-item x-on:click="selectItem(item)" class="cursor-pointer rounded-xl border p-2 transition" x-bind:class="activeId === item.id ? 'border-blue-500 bg-blue-50 ring-1 ring-blue-500 dark:bg-blue-950/30' : 'border-zinc-200 dark:border-zinc-700'">
                            <div class="flex gap-2"><img x-bind:src="item.previewUrl" alt="" class="h-14 w-16 shrink-0 rounded-md bg-zinc-100 object-contain dark:bg-zinc-950"><div class="min-w-0 flex-1"><div class="truncate text-xs font-semibold" x-text="item.name"></div><div class="text-[10px] text-zinc-500" x-text="item.loaded ? `${item.width} × ${item.height} px · ${formatBytes(item.bytes)}` : 'Reading image…'"></div><div x-show="item.result" class="mt-1 text-[10px] font-semibold text-emerald-700 dark:text-emerald-300" x-text="item.result ? `${item.result.width} × ${item.result.height} · ${formatBytes(item.result.bytes)}` : ''"></div></div><button type="button" x-on:click.stop="removeItem(item)" class="self-start rounded p-1 text-xs text-red-600" aria-label="{{ __('Remove image') }}">✕</button></div>
                            <div x-show="item.error" x-text="item.error" class="mt-1 text-[10px] font-semibold text-red-600"></div>
                            <div x-show="item.result?.warning" x-text="item.result?.warning" class="mt-1 text-[10px] leading-4 text-amber-700 dark:text-amber-300"></div>
                            <button data-image-download-one x-show="item.result" type="button" x-on:click.stop="downloadItem(item)" class="mt-2 w-full rounded-md border border-emerald-300 px-2 py-1 text-[11px] font-semibold text-emerald-700 dark:border-emerald-800 dark:text-emerald-300">{{ __('Download result') }}</button>
                        </article>
                    </template>
                </div>
            </section>

            <section data-image-editor-panel class="flex min-h-[560px] min-w-0 flex-col overflow-hidden rounded-xl border border-zinc-200 bg-zinc-950 shadow-sm dark:border-zinc-700 lg:min-h-0">
                <div class="flex shrink-0 flex-wrap items-center justify-between gap-2 border-b border-zinc-700 bg-zinc-900 px-3 py-2 text-white"><div><div class="text-sm font-semibold">{{ __('Crop & preview') }}</div><div class="text-[10px] text-zinc-400" x-text="active ? `${active.name} · drag the frame or its corners` : 'Select an image from the left'"></div></div><div class="flex gap-1.5"><button data-image-rotate-left type="button" x-on:click="rotate(-1)" x-bind:disabled="!active" class="rounded-md border border-zinc-600 px-2 py-1 text-xs disabled:opacity-30">↶ {{ __('Rotate') }}</button><button data-image-rotate-right type="button" x-on:click="rotate(1)" x-bind:disabled="!active" class="rounded-md border border-zinc-600 px-2 py-1 text-xs disabled:opacity-30">↷</button><button type="button" x-on:click="settings.flipX = !settings.flipX; schedulePreview()" x-bind:disabled="!active" class="rounded-md border border-zinc-600 px-2 py-1 text-xs disabled:opacity-30">↔ {{ __('Flip') }}</button><button data-image-reset-edits type="button" x-on:click="resetEdits" x-bind:disabled="!active" class="rounded-md border border-zinc-600 px-2 py-1 text-xs disabled:opacity-30">{{ __('Reset') }}</button></div></div>
                <div class="grid min-h-0 flex-1 grid-rows-[minmax(260px,1fr)_190px]">
                    <div x-ref="editorViewport" data-image-editor-viewport class="image-toolkit-editor relative min-h-0 overflow-hidden" x-on:pointermove="cropPointerMove($event)" x-on:pointerup="cropPointerUp($event)" x-on:pointercancel="cropPointerUp($event)">
                        <canvas x-ref="editorCanvas" data-image-editor-canvas class="absolute inset-0"></canvas>
                        <div x-show="active?.loaded" class="image-toolkit-crop" x-bind:style="cropStyle" x-on:pointerdown="cropPointerDown($event, 'move')">
                            <span class="image-toolkit-handle -left-2 -top-2 cursor-nwse-resize" x-on:pointerdown.stop="cropPointerDown($event, 'nw')"></span><span class="image-toolkit-handle -right-2 -top-2 cursor-nesw-resize" x-on:pointerdown.stop="cropPointerDown($event, 'ne')"></span><span class="image-toolkit-handle -bottom-2 -left-2 cursor-nesw-resize" x-on:pointerdown.stop="cropPointerDown($event, 'sw')"></span><span class="image-toolkit-handle -bottom-2 -right-2 cursor-nwse-resize" x-on:pointerdown.stop="cropPointerDown($event, 'se')"></span>
                        </div>
                        <div x-show="!active" class="absolute inset-0 flex items-center justify-center text-center text-sm text-zinc-400"><div><div class="mb-2 text-4xl">▧</div>{{ __('Add an image to start editing') }}</div></div>
                    </div>
                    <div class="flex min-h-0 items-center gap-3 border-t border-zinc-700 bg-zinc-900 p-3 text-white"><div class="flex min-w-0 flex-1 items-center justify-center self-stretch overflow-hidden rounded-lg bg-zinc-800"><canvas x-ref="outputCanvas" data-image-output-preview class="max-h-full max-w-full object-contain"></canvas><span x-show="!active" class="text-xs text-zinc-500">{{ __('Output preview') }}</span></div><div class="w-40 shrink-0 text-[10px] text-zinc-400"><div class="font-semibold text-white">{{ __('Live output') }}</div><div data-image-output-dimensions class="mt-1" x-text="`${outputDimensions.width} × ${outputDimensions.height} px`"></div><div x-show="settings.unit === 'mm'" x-text="`${settings.width} × ${settings.height} mm at ${settings.dpi} DPI`"></div><p x-show="qualityWarning" x-text="qualityWarning" class="mt-2 leading-4 text-amber-300"></p><p x-show="settings.format === 'jpeg'" class="mt-2 leading-4">{{ __('JPG output uses a white background for transparent areas.') }}</p></div></div>
                </div>
            </section>

            <aside data-image-settings-panel class="flex min-h-[520px] min-w-0 flex-col overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-900 lg:min-h-0">
                <div class="border-b border-zinc-200 px-3 py-2 dark:border-zinc-700"><div class="text-sm font-semibold">{{ __('Output settings') }}</div><div class="text-[11px] text-zinc-500">{{ __('Enter the exact portal requirements.') }}</div></div>
                <div class="min-h-0 flex-1 space-y-3 overflow-y-auto p-3">
                    <label class="block text-[11px] font-semibold">{{ __('Starting preset') }}<select data-image-preset x-model="settings.preset" x-on:change="applyPreset($event.target.value)" class="mt-1 w-full rounded-lg border-zinc-300 py-1.5 text-xs dark:border-zinc-600 dark:bg-zinc-900"><template x-for="preset in presets" :key="preset.key"><option x-bind:value="preset.key" x-text="preset.label"></option></template></select></label>
                    <p class="rounded-md bg-amber-50 px-2 py-1.5 text-[10px] leading-4 text-amber-800 dark:bg-amber-950/40 dark:text-amber-200">{{ __('Presets are editable starting points. Always match the dimensions and KB limit shown by the destination portal.') }}</p>
                    <div><div class="mb-1 text-[11px] font-semibold">{{ __('Dimensions') }}</div><div class="grid grid-cols-2 rounded-lg bg-zinc-100 p-0.5 text-xs dark:bg-zinc-800"><button data-image-unit="px" type="button" x-on:click="changeUnit('px')" class="rounded-md py-1.5" x-bind:class="settings.unit === 'px' ? 'bg-white shadow dark:bg-zinc-700' : ''">{{ __('Pixels') }}</button><button data-image-unit="mm" type="button" x-on:click="changeUnit('mm')" class="rounded-md py-1.5" x-bind:class="settings.unit === 'mm' ? 'bg-white shadow dark:bg-zinc-700' : ''">{{ __('mm + DPI') }}</button></div></div>
                    <div class="grid grid-cols-2 gap-2"><label class="text-[10px] font-semibold">{{ __('Width') }}<input data-image-width x-bind:value="settings.width" x-on:change="changeDimension('width', $event)" type="number" min="0.01" step="0.01" class="mt-1 w-full rounded-lg border-zinc-300 py-1.5 text-xs dark:border-zinc-600 dark:bg-zinc-900"></label><label class="text-[10px] font-semibold">{{ __('Height') }}<input data-image-height x-bind:value="settings.height" x-on:change="changeDimension('height', $event)" type="number" min="0.01" step="0.01" class="mt-1 w-full rounded-lg border-zinc-300 py-1.5 text-xs dark:border-zinc-600 dark:bg-zinc-900"></label></div>
                    <div class="flex items-center justify-between gap-2"><label class="flex items-center gap-2 text-[10px]"><input data-image-lock-aspect x-model="settings.lockAspect" type="checkbox" class="rounded border-zinc-300">{{ __('Lock current ratio') }}</label><label x-show="settings.unit === 'mm'" class="flex items-center gap-1 text-[10px] font-semibold">{{ __('DPI') }}<input data-image-dpi x-model.number="settings.dpi" x-on:change="settings.preset = 'custom'; schedulePreview()" type="number" min="36" max="1200" class="w-16 rounded border-zinc-300 py-1 text-xs dark:border-zinc-600 dark:bg-zinc-900"></label></div>
                    <label class="block text-[11px] font-semibold">{{ __('Fit inside output') }}<select data-image-fit x-model="settings.fit" x-on:change="schedulePreview()" class="mt-1 w-full rounded-lg border-zinc-300 py-1.5 text-xs dark:border-zinc-600 dark:bg-zinc-900"><option value="cover">{{ __('Crop to fill — no stretching') }}</option><option value="contain">{{ __('Contain full crop — add background') }}</option></select></label>
                    <div class="grid grid-cols-2 gap-2"><label class="text-[11px] font-semibold">{{ __('Format') }}<select data-image-format x-model="settings.format" x-on:change="schedulePreview()" class="mt-1 w-full rounded-lg border-zinc-300 py-1.5 text-xs dark:border-zinc-600 dark:bg-zinc-900"><option value="jpeg">JPG</option><option value="png">PNG</option><option value="webp">WebP</option></select></label><label class="text-[11px] font-semibold">{{ __('Quality') }}<input data-image-quality x-model.number="settings.quality" x-on:input="schedulePreview()" type="range" min="1" max="100" class="mt-3 w-full"><span class="block text-right text-[10px]" x-text="settings.quality + '%' "></span></label></div>
                    <div class="rounded-lg border border-zinc-200 p-2.5 dark:border-zinc-700"><label class="flex items-center gap-2 text-[11px] font-semibold"><input data-image-target-enabled x-model="settings.targetEnabled" type="checkbox" class="rounded border-zinc-300">{{ __('Compress to a target size') }}</label><label x-show="settings.targetEnabled" class="mt-2 flex items-center gap-2 text-[10px]"><input data-image-target-kb x-model.number="settings.targetKb" type="number" min="1" max="25000" class="min-w-0 flex-1 rounded-lg border-zinc-300 py-1.5 text-xs dark:border-zinc-600 dark:bg-zinc-900"><span>KB maximum</span></label><p class="mt-1 text-[10px] leading-4 text-zinc-500">{{ __('Best effort below the limit. Exact dimensions are never silently reduced; impossible targets show a warning.') }}</p></div>
                    <template x-for="error in settingsErrors" :key="error"><p data-image-settings-error x-text="error" class="text-[10px] font-semibold text-red-600"></p></template>
                </div>
            </aside>
        </main>

        <footer data-image-output-toolbar class="flex shrink-0 flex-wrap items-center justify-between gap-2 rounded-xl border border-zinc-200 bg-white px-3 py-2 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
            <div class="min-w-0"><div class="text-xs font-semibold">{{ __('Process locally') }}</div><div class="truncate text-[10px] text-zinc-500">{{ __('Images are processed sequentially to limit browser memory. Originals are never overwritten.') }}</div></div>
            <div class="flex items-center gap-2"><flux:button data-image-process type="button" x-on:click="processAll(false)" x-bind:disabled="!canProcess" variant="outline">{{ __('Process all') }}</flux:button><flux:button data-image-process-download type="button" x-on:click="processAll(true)" x-bind:disabled="!canProcess" variant="primary" icon="arrow-down-tray"><span x-show="!processing">{{ __('Process & download all') }}</span><span x-show="processing">{{ __('Processing…') }}</span></flux:button></div>
        </footer>
    </div>
</div>

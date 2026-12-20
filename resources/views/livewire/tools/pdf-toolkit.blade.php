<div x-data="pdfToolkit" wire:ignore class="flex min-h-screen flex-col gap-2 p-3 lg:h-dvh lg:min-h-0 lg:overflow-hidden" x-cloak>
    <header class="flex shrink-0 items-center gap-4 rounded-xl border border-zinc-300 p-3 dark:border-zinc-700">
        <flux:button :href="route('tools.index')" icon="arrow-left" variant="ghost">Back to Operator Tools</flux:button>
        <flux:heading size="lg">PDF Toolkit</flux:heading>
        <span class="text-xs text-emerald-600">Private · browser only</span>
    </header>
    <p class="shrink-0 rounded-lg bg-blue-950 p-2 text-xs text-white">Files are processed locally. Editing signed PDFs invalidates signatures. Encrypted PDFs are not supported.</p>
    <p x-show="error" x-text="error" role="alert" class="text-sm text-red-500"></p>
    <main class="grid min-h-0 flex-1 gap-2 lg:grid-cols-[260px_minmax(0,1fr)_280px]">
        <section class="flex min-h-0 min-w-0 flex-col gap-2 overflow-hidden rounded-xl border border-zinc-300 p-3 dark:border-zinc-700">
            <label class="block cursor-pointer rounded-lg bg-blue-600 p-3 text-center text-sm font-semibold text-white">Add PDF or images<input type="file" multiple accept=".pdf,image/jpeg,image/png" class="sr-only" x-on:change="add($event)" x-bind:disabled="busy"></label>
            <p class="text-xs" x-text="`${entries.length} files selected`"></p><p class="text-xs">20 files · 50 MB total · 200 output pages</p>
            <div class="min-h-0 flex-1 space-y-2 overflow-y-auto"><template x-for="(entry,i) in entries" :key="entry.id">
                <article class="space-y-2 rounded-lg border border-zinc-300 p-2 dark:border-zinc-700">
                    <p class="truncate text-xs font-semibold" x-text="entry.name" x-bind:title="entry.name"></p>
                    <label x-show="entry.pdf" class="block text-xs">Pages (blank = all)<input x-model="entry.range" x-on:input="invalidate()" placeholder="1,3-5" class="mt-1 w-full rounded border p-1 dark:bg-zinc-900" x-bind:disabled="busy"></label>
                    <label x-show="entry.pdf" class="block text-xs">Rotation<select x-model.number="entry.rotation" x-on:change="invalidate()" class="ml-2 rounded border dark:bg-zinc-900" x-bind:disabled="busy"><option value="0">0°</option><option value="90">90°</option><option value="180">180°</option><option value="270">270°</option></select></label>
                    <div class="flex gap-2 text-xs"><button type="button" x-on:click="move(i,-1)" x-bind:disabled="busy || i===0">↑ Up</button><button type="button" x-on:click="move(i,1)" x-bind:disabled="busy || i===entries.length-1">↓ Down</button><button type="button" class="text-red-500" x-on:click="remove(i)" x-bind:disabled="busy">Remove</button></div>
                </article>
            </template></div>
        </section>
        <section class="flex min-h-[420px] min-w-0 flex-col overflow-hidden rounded-xl lg:min-h-0 border border-zinc-300 p-3 dark:border-zinc-700">
            <flux:heading>Generated PDF preview</flux:heading>
            <p class="my-2 text-xs">Generate again after changing settings.</p>
            <iframe x-show="url" x-bind:src="url ? url + '#view=Fit' : 'about:blank'" title="Generated PDF preview" class="min-h-0 flex-1 w-full"></iframe>
            <p x-show="!url" class="m-auto text-sm text-zinc-500">Select files and click Generate PDF.</p>
        </section>
        <aside class="space-y-3 rounded-xl border border-zinc-300 p-3 dark:border-zinc-700">
            <flux:heading>Image page settings</flux:heading>
            <p class="text-xs">Existing PDF pages retain their size.</p>
            <label class="block text-sm">A4 orientation<select x-model="landscape" x-on:change="invalidate()" class="mt-1 w-full rounded border dark:bg-zinc-900" x-bind:disabled="busy"><option value="portrait">Portrait</option><option value="landscape">Landscape</option></select></label>
            <label class="block text-sm">Margin (mm)<input type="number" min="0" max="104" x-model.number="margin" x-on:input="invalidate()" x-bind:disabled="busy" class="mt-1 w-full rounded border dark:bg-zinc-900"></label>
        </aside>
    </main>
    <footer class="flex shrink-0 flex-wrap items-center justify-between gap-2 rounded-xl border border-zinc-300 p-3 dark:border-zinc-700">
        <label class="flex min-w-0 flex-1 items-center gap-2 text-xs font-semibold">Output filename <input x-model="filename" maxlength="120" placeholder="kdh-document" class="min-w-0 w-48 rounded-lg border border-zinc-300 px-2 py-2 text-sm dark:border-zinc-600 dark:bg-zinc-900"><span>.pdf</span></label><div class="flex shrink-0 gap-2"><button type="button" x-on:click="generate" x-bind:disabled="busy || !entries.length" class="rounded-lg bg-blue-600 px-4 py-2 text-white disabled:opacity-50" x-text="busy ? 'Processing…' : 'Generate PDF'"></button>
        <a x-show="url" x-bind:href="url" x-bind:download="downloadName" class="rounded-lg bg-emerald-700 px-4 py-2 text-white">Download PDF</a></div>
    </footer>
</div>

<x-layouts::app.sidebar :title="$title ?? null">
    <flux:main class="min-w-0">
        <div class="mx-auto w-full max-w-[1440px]">
            {{ $slot }}
        </div>
    </flux:main>
</x-layouts::app.sidebar>

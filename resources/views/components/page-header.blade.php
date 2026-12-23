@props(['title', 'subtitle' => null, 'eyebrow' => null, 'backHref' => null, 'backLabel' => null])

<div {{ $attributes->merge(['class' => 'mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between']) }}>
    <div class="min-w-0">
        @if($backHref)
            <a href="{{ $backHref }}" wire:navigate class="mb-2 inline-flex items-center gap-1 text-xs font-semibold text-zinc-500 transition hover:text-zinc-900 dark:hover:text-white">
                <flux:icon.arrow-left class="size-3.5" />
                {{ $backLabel ?? __('Back') }}
            </a>
        @endif
        @if($eyebrow)
            <div class="kdh-eyebrow mb-1">{{ $eyebrow }}</div>
        @endif
        <h1 class="kdh-display truncate text-2xl sm:text-[28px] sm:leading-tight">{{ $title }}</h1>
        @if($subtitle)
            <p class="mt-1 max-w-3xl text-sm text-zinc-500 dark:text-zinc-400">{{ $subtitle }}</p>
        @endif
    </div>
    @if(trim($slot) !== '')
        <div class="flex shrink-0 flex-wrap items-center gap-2">
            {{ $slot }}
        </div>
    @endif
</div>

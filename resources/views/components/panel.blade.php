@props(['title' => null, 'subtitle' => null, 'padding' => true, 'icon' => null])

<section {{ $attributes->merge(['class' => 'kdh-card overflow-hidden']) }}>
    @if($title || isset($actions))
        <header class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-100 px-5 py-3.5 dark:border-zinc-700">
            <div class="flex min-w-0 items-center gap-2.5">
                @if($icon)
                    <flux:icon :name="$icon" class="size-4 shrink-0 text-gold-600 dark:text-gold-300" />
                @endif
                <div class="min-w-0">
                    @if($title)<h2 class="truncate font-display text-[15px] font-bold text-zinc-900 dark:text-white">{{ $title }}</h2>@endif
                    @if($subtitle)<p class="truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $subtitle }}</p>@endif
                </div>
            </div>
            @isset($actions)
                <div class="flex shrink-0 flex-wrap items-center gap-2">{{ $actions }}</div>
            @endisset
        </header>
    @endif
    <div class="{{ $padding ? 'p-5' : '' }}">
        {{ $slot }}
    </div>
</section>

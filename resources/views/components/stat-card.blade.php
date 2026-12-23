@props(['label', 'value', 'hint' => null, 'icon' => null, 'color' => 'zinc', 'href' => null, 'size' => 'md'])

@php
    $tag = $href ? 'a' : 'div';
    $palette = [
        'zinc' => ['text-zinc-500', 'bg-zinc-100 dark:bg-zinc-700/60'],
        'green' => ['text-leaf', 'bg-emerald-50 dark:bg-emerald-950/40'],
        'red' => ['text-red-600', 'bg-red-50 dark:bg-red-950/40'],
        'amber' => ['text-amber-600', 'bg-amber-50 dark:bg-amber-950/40'],
        'blue' => ['text-sky-600', 'bg-sky-50 dark:bg-sky-950/40'],
        'gold' => ['text-gold-600 dark:text-gold-300', 'bg-gold-50 dark:bg-gold-900/40'],
    ];
    [$fg, $chip] = $palette[$color] ?? $palette['zinc'];
    $valueSize = $size === 'lg' ? 'text-[34px]' : 'text-[26px]';
@endphp

<{{ $tag }} @if($href) href="{{ $href }}" wire:navigate @endif {{ $attributes->merge(['class' => 'kdh-card group relative flex flex-col gap-3 p-4 '.($href ? 'transition hover:-translate-y-0.5 hover:border-gold-300 hover:shadow-float' : '')]) }}>
    <div class="flex items-start justify-between gap-2">
        <span class="kdh-eyebrow pt-1">{{ $label }}</span>
        @if($icon)
            <span class="grid size-8 shrink-0 place-items-center rounded-lg {{ $chip }}">
                <flux:icon :name="$icon" class="size-4 {{ $fg }}" />
            </span>
        @endif
    </div>
    <div class="kdh-display kdh-money {{ $valueSize }} leading-none">{{ $value }}</div>
    @if($hint)
        <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ $hint }}</div>
    @endif
</{{ $tag }}>

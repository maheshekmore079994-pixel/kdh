@props(['icon' => 'inbox', 'title', 'description' => null, 'compact' => false])

<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center rounded-2xl border border-dashed border-zinc-300 px-6 text-center dark:border-zinc-700 '.($compact ? 'py-8' : 'py-14')]) }}>
    <span class="mb-3 grid size-12 place-items-center rounded-2xl bg-zinc-100 text-zinc-400 dark:bg-zinc-700/60">
        <flux:icon :name="$icon" class="size-6" />
    </span>
    <div class="font-display text-base font-bold text-zinc-900 dark:text-white">{{ $title }}</div>
    @if($description)
        <p class="mt-1 max-w-md text-sm text-zinc-500 dark:text-zinc-400">{{ $description }}</p>
    @endif
    @if(trim($slot) !== '')
        <div class="mt-4 flex flex-wrap justify-center gap-2">{{ $slot }}</div>
    @endif
</div>

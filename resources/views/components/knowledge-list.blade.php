@props(['title', 'items' => [], 'ordered' => false])

<div>
    <h3 class="font-semibold text-zinc-900 dark:text-white">{{ $title }}</h3>
    @if(!empty($items))
        @if($ordered)
            <ol class="mt-2 list-decimal space-y-1.5 ps-5 text-sm leading-6 text-zinc-600 dark:text-zinc-300">
                @foreach($items as $item)<li>{{ $item }}</li>@endforeach
            </ol>
        @else
            <ul class="mt-2 list-disc space-y-1.5 ps-5 text-sm leading-6 text-zinc-600 dark:text-zinc-300">
                @foreach($items as $item)<li>{{ $item }}</li>@endforeach
            </ul>
        @endif
    @else
        <p class="mt-2 text-sm text-zinc-500">{{ __('Confirm on the official portal.') }}</p>
    @endif
</div>

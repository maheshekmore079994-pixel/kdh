<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body data-tool-layout class="min-h-screen bg-zinc-100 dark:bg-zinc-950">
        {{ $slot }}

        @persist('toast')
            <flux:toast.group>
                <flux:toast position="top right" />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>

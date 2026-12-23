<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-paper antialiased dark:bg-zinc-900">
        @php($name = setting('business.name', config('app.name')))
        <div class="grid min-h-svh lg:grid-cols-[1.05fr_1fr]">
            <aside class="relative hidden overflow-hidden bg-ink text-white lg:flex lg:flex-col lg:justify-between lg:p-12">
                <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                    <div class="absolute -left-32 -top-32 size-[28rem] rounded-full bg-gold-400/15 blur-3xl"></div>
                    <img src="{{ asset('images/brand/kdh-signature-wave.svg') }}" alt="" class="absolute inset-x-0 bottom-0 w-full opacity-70" />
                </div>
                <div class="relative flex items-center gap-3">
                    <img src="{{ asset('images/brand/kdh-mark.png') }}" alt="" class="h-12 w-auto object-contain" />
                    <span class="font-display text-sm font-extrabold tracking-[0.14em]">KHADAVLI <span class="text-gold-300">DIGITAL HUB</span></span>
                </div>
                <div class="relative max-w-lg pb-32">
                    <div class="kdh-eyebrow text-gold-300">{{ __('Staff workspace') }}</div>
                    <h1 class="mt-4 font-display text-5xl font-extrabold leading-[1.02] tracking-tight xl:text-6xl">{{ __('Bill it. Track it. Hand it over.') }}</h1>
                    <p class="mt-5 text-lg leading-relaxed text-zinc-300">{{ setting('business.tagline', __('Printing & Online Services')) }} — {{ __('billing, jobs, Scan & Print and the day’s cash in one place.') }}</p>
                    <ul class="mt-8 grid grid-cols-3 gap-4 text-sm text-zinc-400">
                        <li class="border-t border-white/10 pt-3"><span class="block font-bold text-white">{{ __('Counter') }}</span>{{ __('bills & receipts') }}</li>
                        <li class="border-t border-white/10 pt-3"><span class="block font-bold text-white">{{ __('Jobs') }}</span>{{ __('status & pickups') }}</li>
                        <li class="border-t border-white/10 pt-3"><span class="block font-bold text-white">{{ __('Scan & Print') }}</span>{{ __('customer uploads') }}</li>
                    </ul>
                </div>
                <div class="relative text-xs text-zinc-500">{{ __('Staff access only.') }} · {{ $name }}</div>
            </aside>

            <main class="flex items-center justify-center p-6 md:p-10">
                <div class="w-full max-w-sm">
                    <a href="{{ route('home') }}" class="mb-8 flex flex-col items-center gap-2 lg:hidden" wire:navigate>
                        <img src="{{ asset('images/brand/kdh-mark.png') }}" alt="{{ $name }}" class="h-20 w-auto object-contain" />
                        <span class="font-display text-sm font-extrabold tracking-[0.14em] text-zinc-900 dark:text-white">KHADAVLI <span class="text-gold-600">DIGITAL HUB</span></span>
                    </a>
                    <div class="kdh-card p-6 sm:p-8">
                        <div class="flex flex-col gap-6">
                            {{ $slot }}
                        </div>
                    </div>
                    <p class="mt-6 text-center text-xs text-zinc-500">{{ __('Staff access only.') }} · <a href="{{ route('home') }}" class="underline-offset-2 hover:underline">{{ __('Public website') }}</a></p>
                </div>
            </main>
        </div>
        @fluxScripts
    </body>
</html>

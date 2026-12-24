@props(["title", "business" => []])
{{-- Public, mobile-first shell for the Scan & Print customer pages. No app chrome, no auth. --}}
@php
    $businessName = ($business['name'] ?? '') ?: config('app.name');
    $phoneDigits = preg_replace('/\D/', '', (string) ($business['phone'] ?? ''));
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <meta name="robots" content="{{ $robots ?? 'noindex, nofollow' }}">
    <meta name="theme-color" content="#15130f">
    {{ $head ?? '' }}
    <title>{{ $title }} · {{ $businessName }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-paper text-zinc-900 antialiased">
<header class="bg-ink text-white">
    <div class="mx-auto flex max-w-lg items-center gap-3 px-5 py-4">
        <img src="{{ asset('images/brand/kdh-master-emblem.webp') }}" class="h-11 w-11 object-contain" alt="">
        <div class="min-w-0">
            <p class="truncate font-display text-sm font-extrabold uppercase tracking-wide">{{ $businessName }}</p>
            <p class="truncate text-xs text-white/60">{{ __('Scan & Print') }} · {{ __('Upload from your phone, collect at the counter') }}</p>
        </div>
    </div>
</header>
<main class="mx-auto max-w-lg px-4 pb-16 pt-5 sm:px-6">
    {{ $slot }}
</main>
<footer class="mx-auto max-w-lg px-5 pb-10 text-xs text-zinc-500">
    <p>{{ $businessName }}@if($phoneDigits !== '') · <a class="underline" href="tel:+91{{ substr($phoneDigits, -10) }}">{{ __('Call the shop') }}</a>@endif</p>
    <p class="mt-1">{{ __('Files are deleted automatically after 24 hours. We never ask for UPI PINs or OTPs.') }}</p>
</footer>
@fluxScripts
</body>
</html>

<!DOCTYPE html>
<html lang="{{ $lang ?? 'en' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @php
        $businessName = $business['name'] ?: config('app.name');
        $phoneLink = tel_link($business['phone'] ?? null);
        $whatsappDigits = preg_replace('/\D/', '', (string) ($business['whatsapp'] ?? ''));
        if (strlen($whatsappDigits) === 10) { $whatsappDigits = '91'.$whatsappDigits; }
        $addressText = collect([$business['address'] ?? null, $business['city'] ?? null, $business['state'] ?? null, $business['pincode'] ?? null])->filter()->join(', ');
        $isHome = request()->routeIs('home');
        $scanPrintOn = app(\App\Services\SettingsService::class)->scanPrintEnabled();
        // Built here, not inside the script tag: Blade compiles a literal @context there as its own directive.
        $schema = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'LocalBusiness',
            'name' => $businessName,
            'url' => url('/'),
            'telephone' => $phoneLink ? substr($phoneLink, 4) : null,
            'email' => $business['email'] ?: null,
            'image' => asset('images/brand/kdh-master-emblem.webp'),
            'hasMap' => ($business['map_url'] ?? null) ?: null,
            'address' => array_filter([
                '@type' => 'PostalAddress',
                'streetAddress' => $business['address'] ?: null,
                'addressLocality' => $business['city'] ?: null,
                'addressRegion' => $business['state'] ?: null,
                'postalCode' => $business['pincode'] ?: null,
                'addressCountry' => 'IN',
            ]),
        ]);
    @endphp
    <title>{{ isset($pageTitle) ? $pageTitle.' · '.$businessName : $businessName.' — '.__('Printing, Xerox & Online Services in Khadavli') }}</title>
    <meta name="description" content="{{ $metaDescription ?? ($site['meta_description'] ?: $businessName.' — '.($business['tagline'] ?: 'Printing, documents, online applications, bookings and digital services near Khadavli Railway Station.')) }}">
    <link rel="canonical" href="{{ url()->current() }}">
    <meta property="og:title" content="{{ $pageTitle ?? $businessName }}">
    <meta property="og:description" content="{{ $metaDescription ?? ($site['meta_description'] ?: $business['tagline']) }}">
    <meta property="og:image" content="{{ asset('images/brand/kdh-master-emblem.webp') }}">
    <meta property="og:type" content="website">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="apple-touch-icon" href="{{ asset('images/brand/kdh-master-emblem.webp') }}">
    @vite(['resources/css/site.css'])
    <script type="application/ld+json">
    {!! json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}
    </script>
</head>
<body class="site {{ $isHome ? 'site-home' : 'site-inner' }}">
    <div class="noise" aria-hidden="true"></div>
    <div class="cursor" id="cursor" aria-hidden="true"></div>

    <header class="header" id="header">
        <div class="wrap nav">
            <a href="{{ route('home') }}" class="brand-link" data-hover aria-label="{{ $businessName }} home">
                <img class="brand-logo-exact" src="{{ asset('images/brand/kdh-horizontal-dark.webp') }}" alt="{{ $businessName }}">
            </a>

            <nav class="nav-mid" aria-label="Primary navigation">
                <a href="{{ $isHome ? '#services' : route('home').'#services' }}" data-hover>{{ __('Services') }}</a>
                <a href="{{ $isHome ? '#why' : route('home').'#why' }}" data-hover>{{ __('Why KDH') }}</a>
                <a href="{{ route('site.about') }}" data-hover>{{ __('About') }}</a>
                <a href="{{ route('site.contact') }}" data-hover>{{ __('Contact') }}</a>
                @if($scanPrintOn)<a href="{{ route('scan-print.customer') }}" data-hover>{{ __('Scan & Print') }}</a>@endif
            </nav>

            <div class="nav-right">
                <div class="status"><span class="status-dot"></span>{{ __('Open for digital work') }}</div>
                @if($whatsappDigits)
                    <a class="pill" href="https://wa.me/{{ $whatsappDigits }}" target="_blank" rel="noopener" data-hover>{{ __('WhatsApp') }} ↗</a>
                @elseif($phoneLink)
                    <a class="pill" href="{{ $phoneLink }}" data-hover>{{ __('Call') }} ↗</a>
                @endif
            </div>

            <button class="mobile-menu-toggle" id="mobileMenuToggle" type="button"
                    aria-label="{{ __('Open menu') }}" aria-controls="mobileMenu" aria-expanded="false">
                <span></span><span></span>
            </button>
        </div>
    </header>

    <aside class="mobile-menu" id="mobileMenu" aria-hidden="true">
        <nav class="mobile-menu-nav" aria-label="Mobile navigation">
            <a href="{{ $isHome ? '#services' : route('home').'#services' }}">{{ __('Services') }}</a>
            <a href="{{ $isHome ? '#why' : route('home').'#why' }}">{{ __('Why KDH') }}</a>
            <a href="{{ route('site.about') }}">{{ __('About') }}</a>
            <a href="{{ route('site.contact') }}">{{ __('Contact') }}</a>
            @if($scanPrintOn)<a href="{{ route('scan-print.customer') }}">{{ __('Scan & Print') }}</a>@endif
        </nav>
        <div class="mobile-menu-actions">
            @if($whatsappDigits)
                <a class="mobile-menu-action primary" href="https://wa.me/{{ $whatsappDigits }}" target="_blank" rel="noopener">{{ __('WhatsApp') }} ↗</a>
            @endif
            @if($phoneLink)
                <a class="mobile-menu-action" href="{{ $phoneLink }}">{{ __('Call now') }}</a>
            @endif
        </div>
    </aside>

    <main id="top">
        @if(!($site['enabled'] ?? true))
            <section class="section dark site-offline">
                <div class="wrap">
                    <div class="kicker">Khadavli Digital Hub</div>
                    <h1 class="section-title">{{ __('We’ll be online shortly.') }}</h1>
                    <p class="hero-lead">{{ __('For help right now, call or WhatsApp us directly.') }}</p>
                </div>
            </section>
        @else
            @yield('content')
        @endif
    </main>

    <footer class="site-footer">
        <div class="wrap site-footer-grid">
            <div>
                <img class="footer-logo-exact" src="{{ asset('images/brand/kdh-horizontal-dark.webp') }}" alt="{{ $businessName }}">
                <p>{{ $business['tagline'] ?: __('Printing, documents, online applications and everyday digital services — handled locally.') }}</p>
            </div>
            <div>
                <h4>{{ __('Explore') }}</h4>
                <ul>
                    <li><a href="{{ route('site.services') }}">{{ __('Services') }}</a></li>
                    @foreach(config('service_pages') as $slug => $servicePage)
                        <li><a href="{{ route('site.service', $slug) }}">{{ __($servicePage['name']) }}</a></li>
                    @endforeach
                    <li><a href="{{ route('site.marathi') }}" lang="mr" hreflang="mr">मराठी</a></li>
                    <li><a href="{{ route('site.about') }}">{{ __('About') }}</a></li>
                    <li><a href="{{ route('site.contact') }}">{{ __('Contact') }}</a></li>
                </ul>
            </div>
            <div>
                <h4>{{ __('Contact') }}</h4>
                <ul>
                    @if($phoneLink)<li><a href="{{ $phoneLink }}">{{ $business['phone'] }}</a></li>@endif
                    @if($business['email'])<li><a href="mailto:{{ $business['email'] }}">{{ $business['email'] }}</a></li>@endif
                    @if($addressText)<li>{{ $addressText }}</li>@endif
                </ul>
            </div>
        </div>
        <div class="wrap site-footer-bottom">
            <span>© {{ date('Y') }} {{ $businessName }}. {{ __('All rights reserved.') }}</span>
            <span><a href="{{ route('site.privacy') }}">{{ __('Privacy') }}</a> · <a href="{{ route('site.terms') }}">{{ __('Terms') }}</a></span>
        </div>
    </footer>

    @if($whatsappDigits)
        <a class="whatsapp-fab" href="https://wa.me/{{ $whatsappDigits }}" target="_blank" rel="noopener" aria-label="{{ __('Chat on WhatsApp') }}" data-hover>
            <svg viewBox="0 0 32 32" width="28" height="28" aria-hidden="true"><path fill="currentColor" d="M16 3C9.4 3 4 8.3 4 14.8c0 2.4.7 4.6 2 6.5L4 29l8-2c1.3.5 2.6.7 4 .7 6.6 0 12-5.3 12-11.9S22.6 3 16 3zm0 21.6c-1.3 0-2.5-.3-3.6-.8l-.3-.1-4.7 1.2 1.3-4.5-.2-.3a9.5 9.5 0 0 1-1.6-5.3C6.9 9.6 11 5.6 16 5.6s9.1 4 9.1 9.2-4.1 9.8-9.1 9.8zm5-7.3c-.3-.1-1.6-.8-1.9-.9-.3-.1-.4-.1-.6.1-.2.3-.7.9-.9 1.1-.2.2-.3.2-.6.1-.3-.1-1.2-.4-2.2-1.4-.8-.7-1.4-1.6-1.5-1.9-.2-.3 0-.4.1-.6l.4-.5.3-.5c.1-.2 0-.4 0-.5l-.9-2c-.2-.5-.4-.4-.6-.4h-.5c-.2 0-.5.1-.7.3-.3.3-1 .9-1 2.3s1 2.7 1.1 2.9c.1.2 2 3 4.8 4.2 1.8.8 2.4.8 3.2.7.5-.1 1.6-.7 1.8-1.3.2-.6.2-1.2.2-1.3-.1-.1-.3-.2-.5-.3z"/></svg>
        </a>
    @endif

    <script>
        const header = document.getElementById('header');
        const cursor = document.getElementById('cursor');
        const setHeader = () => header?.classList.toggle('scrolled', window.scrollY > 28);
        setHeader();
        window.addEventListener('scroll', setHeader, { passive: true });

        const revealObserver = new IntersectionObserver(entries => entries.forEach(entry => {
            if (entry.isIntersecting) entry.target.classList.add('on');
        }), { threshold: .12 });
        document.querySelectorAll('.reveal').forEach(el => revealObserver.observe(el));

        if (window.matchMedia('(pointer:fine)').matches && cursor) {
            window.addEventListener('pointermove', e => {
                cursor.style.left = e.clientX + 'px';
                cursor.style.top = e.clientY + 'px';
            });
            document.querySelectorAll('[data-hover]').forEach(el => {
                el.addEventListener('mouseenter', () => cursor.classList.add('big'));
                el.addEventListener('mouseleave', () => cursor.classList.remove('big'));
            });
        }

        const mobileMenuToggle = document.getElementById('mobileMenuToggle');
        const mobileMenu = document.getElementById('mobileMenu');
        const setMobileMenu = (open) => {
            if (!mobileMenuToggle || !mobileMenu) return;
            mobileMenuToggle.classList.toggle('open', open);
            mobileMenu.classList.toggle('open', open);
            mobileMenuToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            mobileMenu.setAttribute('aria-hidden', open ? 'false' : 'true');
            document.body.classList.toggle('menu-open', open);
        };
        mobileMenuToggle?.addEventListener('click', () => setMobileMenu(!mobileMenu?.classList.contains('open')));
        mobileMenu?.querySelectorAll('a').forEach(link => link.addEventListener('click', () => setMobileMenu(false)));
        window.addEventListener('keydown', event => {
            if (event.key === 'Escape') setMobileMenu(false);
        });

        const heroVisual = document.getElementById('heroVisual');
        if (heroVisual) {
            window.addEventListener('pointermove', e => {
                if (window.innerWidth < 980) return;
                const x = (e.clientX / window.innerWidth - .5) * 22;
                const y = (e.clientY / window.innerHeight - .5) * 18;
                heroVisual.style.transform = 'translate3d(' + x + 'px,' + y + 'px,0)';
            }, { passive: true });
        }
    </script>
</body>
</html>
@extends('site.layout')

@section('content')
    @php
        $phoneLink = tel_link($business['phone'] ?? null);
        $whatsappDigits = preg_replace('/\D/', '', (string) ($business['whatsapp'] ?? ''));
        if (strlen($whatsappDigits) === 10) { $whatsappDigits = '91'.$whatsappDigits; }
        $addressText = collect([$business['address'] ?? null, $business['city'] ?? null, $business['state'] ?? null, $business['pincode'] ?? null])->filter()->join(', ');
    @endphp

    <section class="hero">
        <div class="hero-lines"></div>
        <div class="hero-visual hero-panel" id="heroVisual" aria-hidden="true">
            <div class="hero-panel-grid"></div>
            <div class="hero-panel-line line-a"></div>
            <div class="hero-panel-line line-b"></div>
            <div class="hero-panel-meta"><span>KHADAVLI</span><span>421605</span></div>
            <img class="emblem-ghost" src="{{ asset('images/brand/kdh-master-emblem.webp') }}" alt="">
            <span class="pixel p1"></span><span class="pixel p2"></span><span class="pixel p3"></span>
        </div>

        <div class="wrap">
            <div class="hero-kicker">{{ __('Printing, Xerox & online services · Khadavli') }}</div>
            <h1 class="hero-title">
                <span class="line"><span>{{ __('Digital.') }}</span></span>
                <span class="line"><span class="outline">{{ __('Simple.') }}</span></span>
                <span class="line"><span class="accent">{{ __('Local.') }}</span></span>
            </h1>

            <div class="hero-foot reveal">
                <p class="hero-lead">{{ $site['hero_subtitle'] ?: __('Your neighbourhood digital desk for printing, documents, applications, bookings, design and everyday online work — handled clearly, quickly and responsibly.') }}</p>
                <div class="hero-meta">
                    <a class="cta primary" href="#services" data-hover>{{ __('Explore services') }} ↓</a>
                    @if(app(\App\Services\SettingsService::class)->scanPrintEnabled())<a class="cta" href="{{ route('scan-print.customer') }}" data-hover>{{ __('Print from your phone') }} ↗</a>@endif
                    @if($phoneLink)<a class="cta" href="{{ $phoneLink }}" data-hover>{{ __('Call') }} {{ $business['phone'] }}</a>@endif
                </div>
            </div>

            <div class="mobile-hero-actions">
                @if($whatsappDigits)
                    <a class="mobile-hero-btn primary" href="https://wa.me/{{ $whatsappDigits }}" target="_blank" rel="noopener">{{ __('WhatsApp') }} ↗</a>
                @endif
                @if($phoneLink)
                    <a class="mobile-hero-btn" href="{{ $phoneLink }}">{{ __('Call now') }}</a>
                @endif
                <a class="mobile-hero-btn services" href="#services">{{ __('View services') }} ↓</a>
                @if(app(\App\Services\SettingsService::class)->scanPrintEnabled())<a class="mobile-hero-btn" href="{{ route('scan-print.customer') }}">{{ __('Print from your phone') }} ↗</a>@endif
            </div>
        </div>

        <div class="scroll-hint">{{ __('Scroll to explore') }}</div>
    </section>

    <div class="ticker" aria-hidden="true">
        <div class="ticker-track">
            <span>PRINT <i>✦</i> APPLY <i>✦</i> DESIGN <i>✦</i> BOOK <i>✦</i> DOCUMENT <i>✦</i> CONNECT <i>✦</i></span>
            <span>PRINT <i>✦</i> APPLY <i>✦</i> DESIGN <i>✦</i> BOOK <i>✦</i> DOCUMENT <i>✦</i> CONNECT <i>✦</i></span>
        </div>
    </div>

    <section class="section light" id="services">
        <div class="light-topline"></div>
        <img class="signature" src="{{ asset('images/brand/kdh-signature-wave.svg') }}" alt="" aria-hidden="true">
        <div class="wrap">
            <div class="intro reveal">
                <div>
                    <div class="kicker">01 / {{ __('Services · One hub. Everyday digital work.') }}</div>
                    <h2 class="section-title">{{ __('Less running around.') }}<br><span class="soft">{{ __('More getting done.') }}</span></h2>
                </div>
                <div class="intro-copy"><strong>{{ __('Practical digital services, handled by a real person.') }}</strong><br><br>{{ __('KDH brings the work people usually chase across multiple counters into one reliable place near Khadavli station.') }}</div>
            </div>

            <div class="services-wrap">
                <a class="service reveal" href="{{ route('site.service', 'printing-xerox') }}" data-hover><img class="service-icon" src="{{ asset('images/brand/services/Printing.svg') }}" alt="" aria-hidden="true"><div class="service-name">{{ __('Printing & Xerox') }}</div><div class="service-desc">{{ __('Documents, colour/B&W prints, scans and photocopies.') }}</div><div class="service-arrow">↗</div></a>
                <a class="service reveal" href="{{ route('site.service', 'online-forms') }}" data-hover><img class="service-icon" src="{{ asset('images/brand/services/Online_Forms.svg') }}" alt="" aria-hidden="true"><div class="service-name">{{ __('Online Forms') }}</div><div class="service-desc">{{ __('Applications, registrations and guided online submissions.') }}</div><div class="service-arrow">↗</div></a>
                <a class="service reveal" href="{{ route('site.contact') }}" data-hover><img class="service-icon" src="{{ asset('images/brand/services/Documents.svg') }}" alt="" aria-hidden="true"><div class="service-name">{{ __('Documents') }}</div><div class="service-desc">{{ __('Preparation, scanning, formatting and digital document help.') }}</div><div class="service-arrow">↗</div></a>
                <a class="service reveal" href="{{ route('site.contact') }}" data-hover><img class="service-icon" src="{{ asset('images/brand/services/Ticket_Booking.svg') }}" alt="" aria-hidden="true"><div class="service-name">{{ __('Bookings') }}</div><div class="service-desc">{{ __('Travel and booking assistance through supported providers.') }}</div><div class="service-arrow">↗</div></a>
                <a class="service reveal" href="{{ route('site.contact') }}" data-hover><img class="service-icon" src="{{ asset('images/brand/services/Design.svg') }}" alt="" aria-hidden="true"><div class="service-name">{{ __('Design & DTP') }}</div><div class="service-desc">{{ __('Posters, flex layouts, cards, forms and everyday design work.') }}</div><div class="service-arrow">↗</div></a>
                <a class="service reveal" href="{{ route('site.service', 'passport-size-photos') }}" data-hover><img class="service-icon" src="{{ asset('images/brand/services/Photo_Print.svg') }}" alt="" aria-hidden="true"><div class="service-name">{{ __('Photo Services') }}</div><div class="service-desc">{{ __('Passport-size photos, photo prints and digital image help.') }}</div><div class="service-arrow">↗</div></a>
                <a class="service reveal" href="{{ route('site.service', 'money-transfer-recharge-bill-payment') }}" data-hover><img class="service-icon" src="{{ asset('images/brand/services/Digital_Payments.svg') }}" alt="" aria-hidden="true"><div class="service-name">{{ __('Money & Bills') }}</div><div class="service-desc">{{ __('Money transfer, mobile recharge and bill payment.') }}</div><div class="service-arrow">↗</div></a>
            </div>
        </div>
    </section>

    <section class="section dark feature" id="why">
        <div class="wrap feature-grid">
            <div class="brand-showcase reveal">
                <div class="brand-slab slab-a"></div>
                <div class="brand-slab slab-b"></div>
                <div class="brand-slab slab-c"></div>
                <div class="brand-code">KDH / 01</div>
                <img src="{{ asset('images/brand/kdh-master-emblem.webp') }}" alt="KDH emblem">
                <div class="brand-caption">LOCAL DIGITAL INFRASTRUCTURE<br>FOR EVERYDAY WORK</div>
            </div>

            <div class="feature-copy reveal delay1">
                <div class="kicker">{{ __('Built for the neighbourhood') }}</div>
                <h2>{{ __('Digital help.') }}<br>{{ __('Without the hassle.') }}</h2>
                <p>{{ __('Online work gets frustrating when portals, documents and print settings become the job. KDH makes that process calmer — one nearby place, one clear conversation, one dependable finish.') }}</p>
                <div class="micro-grid">
                    <div class="micro"><b>{{ __('Nearby') }}</b><span>{{ $addressText ?: __('Near Khadavli Railway Station') }}</span></div>
                    <div class="micro"><b>{{ __('Human help') }}</b><span>{{ __('Guidance instead of guesswork') }}</span></div>
                    <div class="micro"><b>{{ __('Fast contact') }}</b><span>{{ __('Call or WhatsApp before visiting') }}</span></div>
                </div>
            </div>
        </div>
    </section>

    <section class="section process">
        <div class="wrap">
            <div class="process-head reveal">
                <div>
                    <div class="kicker">03 / {{ __('Simple by design') }}</div>
                    <h2 class="section-title">{{ __('Three steps.') }}<br><span class="soft">{{ __('No confusion.') }}</span></h2>
                </div>
                <p class="process-note">{{ __('Walk in or message us. We understand the work, explain what is needed, and finish it clearly.') }}</p>
            </div>

            <div class="steps">
                <div class="step reveal"><div class="step-num">01</div><h3>{{ __('Tell us') }}</h3><p>{{ __('Share what you need in person, by call or on WhatsApp.') }}</p></div>
                <div class="step reveal delay1"><div class="step-num">02</div><h3>{{ __('We handle it') }}</h3><p>{{ __('We check the requirement, prepare the work and keep the process simple.') }}</p></div>
                <div class="step reveal delay2"><div class="step-num">03</div><h3>{{ __('Done') }}</h3><p>{{ __('Collect your print, document, receipt or completed service output.') }}</p></div>
            </div>
        </div>
    </section>

    <section class="section contact" id="contact">
        <div class="wrap contact-inner">
            <div>
                <div class="kicker">{{ __('Ready when you are') }}</div>
                <h2 class="contact-title">{{ __('Let’s get') }}<br><span>{{ __('it done.') }}</span></h2>
            </div>

            <div class="contact-foot">
                <div class="contact-links">
                    @if($whatsappDigits)<a class="cta primary" href="https://wa.me/{{ $whatsappDigits }}" target="_blank" rel="noopener" data-hover>{{ __('WhatsApp us') }} ↗</a>@endif
                    @if($phoneLink)<a class="cta" href="{{ $phoneLink }}" data-hover>{{ __('Call now') }}</a>@endif
                    @if($business['map_url'] ?? false)<a class="cta" href="{{ $business['map_url'] }}" target="_blank" rel="noopener" data-hover>{{ __('Get directions') }} ↗</a>@endif
                    @if($business['email'])<a class="cta" href="mailto:{{ $business['email'] }}" data-hover>{{ __('Email') }}</a>@endif
                </div>

                <div class="contact-info">
                    <div class="tiny">{{ __('Visit KDH') }}</div>
                    <strong>{{ $business['name'] }}</strong><br>
                    {{ $addressText ?: __('Near Khadavli Railway Station, Khadavli – 421605') }}
                    @if($business['phone'])<br>{{ $business['phone'] }}@endif
                    @if($business['email']) · {{ $business['email'] }}@endif
                </div>
            </div>
        </div>
    </section>
@endsection
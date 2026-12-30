@extends('site.layout', ['pageTitle' => __('About Us'), 'metaDescription' => __('KHADAVLI DIGITAL HUB is a private printing, Xerox and online services shop near Khadavli Railway Station, Maharashtra.')])

@section('content')
    <section>
        <div class="container grid-2">
            <div>
                <h1>{{ __('About :name', ['name' => $business['name']]) }}</h1>
                @if($site['about'])
                    <div class="prose">{{ $site['about'] }}</div>
                @else
                    <p class="lead">{{ $business['tagline'] ?: __('A local digital services centre.') }}</p>
                    <p class="muted">{{ __('We provide Xerox, printing, scanning, typing, online application and government service assistance for our community. Visit us or get in touch for help with your documents.') }}</p>
                    <p class="muted">{{ __('We are near Khadavli Railway Station (the name is also written Khadavali or Khadawali). We are a private shop, not a government office.') }}</p>
                @endif
            </div>
            <div>
                <img src="{{ asset('images/brand/kdh-mark.png') }}" alt="{{ $business['name'] }}" class="hero-logo">
            </div>
        </div>
    </section>
@endsection

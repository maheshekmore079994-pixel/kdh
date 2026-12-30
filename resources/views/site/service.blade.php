@extends('site.layout', ['pageTitle' => __($page['title']), 'metaDescription' => __($page['description'])])

@section('content')
    @php
        $callLink = tel_link($business['phone'] ?? null);
        $chatLink = $business['whatsapp'] ? 'https://wa.me/'.substr((string) tel_link($business['whatsapp']), 5).'?text='.rawurlencode(__('Hello, I need help with: :service', ['service' => __($page['name'])])) : null;
        $address = collect([$business['address'], $business['city'], $business['state'], $business['pincode']])->filter()->join(', ');
    @endphp
    <section>
        <div class="container">
            <p class="muted"><a href="{{ route('site.services') }}">{{ __('Services') }}</a> / {{ __($page['name']) }}</p>
            <h1>{{ __($page['heading']) }}</h1>
            <p class="lead">{{ __($page['intro']) }}</p>
            <div class="actions">
                @if($callLink)<a href="{{ $callLink }}" class="btn btn-gold">{{ __('Call') }} {{ $business['phone'] }}</a>@endif
                @if($chatLink)<a href="{{ $chatLink }}" class="btn" target="_blank" rel="noopener">{{ __('WhatsApp us') }}</a>@endif
            </div>

            <div class="grid-2" style="margin-top:28px">
                <div class="card">
                    <h2>{{ __('What we do') }}</h2>
                    <ul>@foreach($page['offers'] as $item)<li>{{ __($item) }}</li>@endforeach</ul>
                </div>
                <div class="card">
                    <h2>{{ __('What to bring') }}</h2>
                    <ul>@foreach($page['bring'] as $item)<li>{{ __($item) }}</li>@endforeach</ul>
                </div>
                <div class="card">
                    <h2>{{ __('Common questions') }}</h2>
                    @foreach($page['faqs'] as [$question, $answer])
                        <h3>{{ __($question) }}</h3>
                        <p class="muted">{{ __($answer) }}</p>
                    @endforeach
                </div>
                <div class="card">
                    <h2>{{ __('Find us') }}</h2>
                    <p>{{ $address ?: __('Near Khadavli Railway Station') }}</p>
                    @if(($site['show_opening_hours'] ?? true) && $business['opening_hours'])<p>{{ $business['opening_hours'] }}</p>@endif
                    @if(($site['show_map'] ?? true) && $business['map_url'])<p><a href="{{ $business['map_url'] }}" target="_blank" rel="noopener">{{ __('Open in Google Maps') }}</a></p>@endif
                    <h3>{{ __('Other services') }}</h3>
                    <ul>
                        @foreach($servicePages as $slug => $other)
                            @if($slug !== $currentSlug)<li><a href="{{ route('site.service', $slug) }}">{{ __($other['name']) }}</a></li>@endif
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    </section>
@endsection

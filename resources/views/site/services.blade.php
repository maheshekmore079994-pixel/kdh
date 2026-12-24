@extends('site.layout', ['pageTitle' => __('Services')])

@section('content')
    @php($showPrices = (bool) ($site['show_prices'] ?? false))
    <section>
        <div class="container">
            <h1>{{ __('Services') }}</h1>
            <p class="lead">
                @if($showPrices)
                    {{ __('Everything we offer at :name, with current counter prices. Quantity and finishing can change the final amount — confirm at the counter.', ['name' => $business['name']]) }}
                @else
                    {{ __('Everything we offer at :name. Prices depend on paper size, colour and quantity — ask us for a quote.', ['name' => $business['name']]) }}
                @endif
            </p>
            <div class="grid-2" style="margin-top:28px">
                @forelse($categories as $category)
                    <div class="card">
                        <h3>{{ $category->name }}</h3>
                        @if($category->description)<p class="muted">{{ $category->description }}</p>@endif
                        <ul>
                            @foreach($category->services as $service)
                                <li>
                                    {{ $service->name }}@if($service->description) <span class="muted">— {{ $service->description }}</span>@endif
                                    @if($showPrices)
                                        @if($service->default_price !== null)
                                            <span class="price">{{ money($service->default_price) }} <span class="muted">/ {{ $service->unit }}</span></span>
                                        @elseif($service->variants->isEmpty())
                                            <span class="muted">· {{ __('price at counter') }}</span>
                                        @endif
                                        @if($service->variants->isNotEmpty())
                                            <ul class="variants">
                                                @foreach($service->variants as $variant)
                                                    <li>{{ $variant->name }} <span class="price">{{ money($variant->unit_price) }}</span></li>
                                                @endforeach
                                            </ul>
                                        @endif
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @empty
                    <p class="muted">{{ __('Service details will be published soon.') }}</p>
                @endforelse
            </div>
            <div class="actions" style="margin-top:28px">
                <a href="{{ route('site.contact') }}" class="btn btn-gold">{{ __('Ask about a service') }}</a>
            </div>
        </div>
    </section>
@endsection

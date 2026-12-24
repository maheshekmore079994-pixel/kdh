<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ __('Rate card') }} · {{ $business['name'] }}</title>
<style>
    @page { size: A4; margin: 12mm; }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: Segoe UI, Arial, sans-serif; font-size: 11px; color: #111; }
    .sheet { max-width: 190mm; margin: 0 auto; }
    .biz { text-align: center; border-bottom: 2px solid #d59a2f; padding-bottom: 6px; margin-bottom: 10px; }
    .biz .logo { width: 110px; margin: 0 auto 4px; }
    .biz-name { font-weight: bold; font-size: 16px; }
    .biz-tag, .biz-line { font-size: 10px; color: #444; }
    h1 { text-align: center; margin: 4px 0 10px; font-size: 15px; letter-spacing: .12em; text-transform: uppercase; }
    .cols { column-count: 2; column-gap: 8mm; }
    .cat { break-inside: avoid; margin-bottom: 8px; border: 1px solid #ddd; border-radius: 4px; }
    .cat h2 { margin: 0; padding: 5px 8px; background: #111; color: #fff; font-size: 11px; letter-spacing: .04em; }
    table { width: 100%; border-collapse: collapse; }
    td { padding: 3px 8px; border-bottom: 1px solid #eee; vertical-align: top; }
    tr:last-child td { border-bottom: 0; }
    td.p { text-align: right; white-space: nowrap; font-weight: 600; }
    td.v { padding-left: 18px; color: #444; }
    .ask { color: #8a5a00; font-weight: 500; font-size: 10px; }
    .unit { color: #777; font-weight: normal; font-size: 9.5px; }
    .foot { margin-top: 10px; font-size: 9.5px; color: #555; text-align: center; }
    @media screen { body { background: #e5e5e5; } .sheet { background: #fff; padding: 12mm; margin: 12px auto; box-shadow: 0 2px 10px rgba(0,0,0,.2); } .bar { max-width: 190mm; margin: 12px auto 0; text-align: right; } }
    @media print { .bar { display: none; } }
</style>
</head>
<body>
<div class="bar"><button type="button" onclick="window.print()">{{ __('Print') }}</button></div>
<div class="sheet">
    @include('print.partials.business-header')
    <h1>{{ __('Rate card') }}</h1>
    <div class="cols">
        @foreach($categories as $category)
            <div class="cat">
                <h2>{{ $category->name }}</h2>
                <table>
                    @foreach($category->services as $service)
                        <tr>
                            <td>{{ $service->name }}</td>
                            <td class="p">
                                @if($service->default_price !== null){{ money($service->default_price) }} <span class="unit">/ {{ $service->unit }}</span>
                                @elseif($service->variants->isEmpty())<span class="ask">{{ __('Ask at counter') }}</span>@endif
                            </td>
                        </tr>
                        @foreach($service->variants as $variant)
                            <tr><td class="v">{{ $variant->name }}@if((float) $variant->min_quantity > 1) ({{ __('min :n', ['n' => qty($variant->min_quantity)]) }})@endif</td><td class="p">{{ money($variant->unit_price) }}</td></tr>
                        @endforeach
                    @endforeach
                </table>
            </div>
        @endforeach
    </div>
    <div class="foot">{{ __('Prices in INR, valid as on :date. Taxes as applicable. Prices may change without notice.', ['date' => now()->format('d M Y')]) }}</div>
</div>
</body>
</html>

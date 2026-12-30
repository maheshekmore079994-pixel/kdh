@extends('site.layout', [
    'lang' => 'mr',
    'pageTitle' => 'खडवलीमध्ये झेरॉक्स, प्रिंट आणि ऑनलाइन फॉर्म',
    'metaDescription' => 'खडवली रेल्वे स्टेशनजवळ झेरॉक्स, प्रिंट, स्कॅनिंग, पासपोर्ट फोटो, ऑनलाइन फॉर्म, मनी ट्रान्सफर, मोबाइल रिचार्ज आणि बिल पेमेंट.',
])

@section('content')
    @php
        $callLink = tel_link($business['phone'] ?? null);
        $chatLink = $business['whatsapp'] ? 'https://wa.me/'.substr((string) tel_link($business['whatsapp']), 5) : null;
        $address = collect([$business['address'], $business['city'], $business['state'], $business['pincode']])->filter()->join(', ');
    @endphp
    <section>
        <div class="container">
            <h1 style="line-height:1.25;letter-spacing:0">खडवलीमध्ये झेरॉक्स, प्रिंट आणि ऑनलाइन फॉर्म</h1>
            <p class="lead">खडवली डिजिटल हब हे खडवली रेल्वे स्टेशनजवळचे दुकान आहे. प्रिंट, कागदपत्रे आणि ऑनलाइन कामे एकाच ठिकाणी करून घ्या.</p>
            <div class="actions">
                @if($callLink)<a href="{{ $callLink }}" class="btn btn-gold">कॉल करा {{ $business['phone'] }}</a>@endif
                @if($chatLink)<a href="{{ $chatLink }}" class="btn" target="_blank" rel="noopener">व्हॉट्सअ‍ॅप करा</a>@endif
            </div>

            <div class="grid-2" style="margin-top:28px">
                <div class="card">
                    <h2>झेरॉक्स आणि प्रिंट</h2>
                    <ul>
                        <li>ब्लॅक अँड व्हाइट आणि कलर प्रिंट</li>
                        <li>झेरॉक्स आणि स्कॅनिंग</li>
                        <li>फोटो प्रिंट आणि पासपोर्ट साइज फोटो (किमान ८ प्रती)</li>
                        <li>लॅमिनेशन, स्पायरल आणि हार्ड बाइंडिंग</li>
                    </ul>
                </div>
                <div class="card">
                    <h2>ऑनलाइन फॉर्म</h2>
                    <ul>
                        <li>नोकरी आणि परीक्षा अर्ज</li>
                        <li>प्रवेश आणि शिक्षणाचे फॉर्म</li>
                        <li>सरकारी दाखल्यांचे अर्ज भरण्यासाठी मदत</li>
                        <li>टायपिंग आणि कागदपत्रे अपलोड करणे</li>
                    </ul>
                </div>
                <div class="card">
                    <h2>पैसे पाठवणे आणि बिल</h2>
                    <ul>
                        <li>मनी ट्रान्सफर</li>
                        <li>मोबाइल रिचार्ज</li>
                        <li>बिल पेमेंट</li>
                    </ul>
                    <p class="muted">पैसे देण्यापूर्वी शुल्क विचारा आणि स्क्रीनवरील नाव व नंबर तपासा. पिन किंवा ओटीपी कोणालाही सांगू नका.</p>
                </div>
                <div class="card">
                    <h2>येताना काय आणावे?</h2>
                    <ul>
                        <li>फॉर्मचे नाव किंवा लिंक आणि शेवटची तारीख</li>
                        <li>फॉर्मसाठी लागणारी मूळ कागदपत्रे</li>
                        <li>प्रिंटसाठी मोबाइल किंवा ईमेलमधील फाइल</li>
                        <li>ओटीपीसाठी स्वतःचा मोबाइल</li>
                    </ul>
                </div>
            </div>

            <div class="card" style="margin-top:28px">
                <h2>पत्ता</h2>
                <p>{{ $address ?: 'खडवली रेल्वे स्टेशनजवळ' }}</p>
                @if(($site['show_opening_hours'] ?? true) && $business['opening_hours'])<p>वेळ: {{ $business['opening_hours'] }}</p>@endif
                @if(($site['show_map'] ?? true) && $business['map_url'])<p><a href="{{ $business['map_url'] }}" target="_blank" rel="noopener">गुगल मॅपवर पहा</a></p>@endif
                <p class="muted">हे खासगी दुकान आहे, सरकारी कार्यालय नाही. अर्जावरील निर्णय संबंधित विभाग घेतो.</p>
            </div>
        </div>
    </section>
@endsection

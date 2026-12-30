<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $urls = [
            ['loc' => route('home'), 'priority' => '1.0'],
            ['loc' => route('site.services'), 'priority' => '0.9'],
            ['loc' => route('site.about'), 'priority' => '0.6'],
            ['loc' => route('site.contact'), 'priority' => '0.8'],
            ['loc' => route('site.privacy'), 'priority' => '0.2'],
            ['loc' => route('site.terms'), 'priority' => '0.2'],
        ];

        foreach (array_keys(config('service_pages')) as $slug) {
            $urls[] = ['loc' => route('site.service', $slug), 'priority' => '0.8'];
        }
        $urls[] = ['loc' => route('site.marathi'), 'priority' => '0.8'];

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($urls as $u) {
            $xml .= '  <url><loc>'.e($u['loc'])."</loc><priority>{$u['priority']}</priority></url>\n";
        }
        $xml .= '</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }
}

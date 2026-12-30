<?php

namespace Tests\Feature\Website;

use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocalSeoPagesTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<string> */
    private function urls(): array
    {
        return [
            route('home'), route('site.services'), route('site.about'), route('site.contact'), route('site.marathi'),
            ...array_map(fn (string $slug): string => route('site.service', $slug), array_keys(config('service_pages'))),
        ];
    }

    public function test_every_page_has_its_own_title_description_canonical_and_single_h1(): void
    {
        $titles = $descriptions = [];

        foreach ($this->urls() as $url) {
            $html = (string) $this->get($url)->assertOk()->assertDontSee('noindex')->getContent();

            $this->assertSame(1, preg_match('#<title>(.+?)</title>#s', $html, $title), $url);
            $this->assertSame(1, preg_match('#<meta name="description" content="(.+?)">#s', $html, $description), $url);
            $this->assertSame(1, substr_count($html, '<h1'), $url);
            $this->assertStringContainsString('<link rel="canonical" href="'.$url.'">', $html);
            $this->assertLessThanOrEqual(160, mb_strlen(html_entity_decode($description[1])), $url);

            $titles[] = $title[1];
            $descriptions[] = $description[1];
        }

        $this->assertSame($titles, array_values(array_unique($titles)));
        $this->assertSame($descriptions, array_values(array_unique($descriptions)));
    }

    public function test_sitemap_lists_every_page(): void
    {
        $xml = (string) $this->get(route('site.sitemap'))->assertOk()->getContent();

        foreach ($this->urls() as $url) {
            $this->assertStringContainsString('<loc>'.$url.'</loc>', $xml);
        }
    }

    public function test_service_pages_are_linked_from_home_and_services(): void
    {
        foreach (array_keys(config('service_pages')) as $slug) {
            $link = 'href="'.route('site.service', $slug).'"';
            $this->get(route('home'))->assertSee($link, false);
            $this->get(route('site.services'))->assertSee($link, false);
        }
    }

    public function test_service_and_marathi_pages_use_contact_details_from_settings(): void
    {
        app(SettingsService::class)->setMany([
            'business.whatsapp' => '9199999999',
            'business.address' => 'Test Building',
            'business.opening_hours' => 'Test hours',
            'business.map_url' => 'https://example.test/map',
        ]);

        foreach ([route('site.service', 'online-forms'), route('site.marathi'), route('site.contact')] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('href="tel:+918055000414"', false)
                ->assertSee('https://wa.me/919199999999', false)
                ->assertSee('Test Building')
                ->assertSee('Test hours')
                ->assertSee('https://example.test/map');
        }
    }

    public function test_pages_do_not_invent_an_address_or_hours(): void
    {
        $this->get(route('site.service', 'printing-xerox'))->assertOk()
            ->assertSee('Near Khadavli Railway Station')
            ->assertDontSee('Open in Google Maps');
    }

    public function test_marathi_page_declares_its_language(): void
    {
        $this->get(route('site.marathi'))->assertOk()->assertSee('<html lang="mr">', false);
        $this->get(route('home'))->assertSee('<html lang="en">', false);
    }

    public function test_unknown_service_page_is_not_found(): void
    {
        $this->get('/services/unknown')->assertNotFound();
    }
}

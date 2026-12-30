<?php

namespace Tests\Feature\Website;

use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PublicContactLinksTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string}> */
    public static function publicPages(): array
    {
        return [
            'home' => ['home'],
            'services' => ['site.services'],
            'about' => ['site.about'],
            'contact' => ['site.contact'],
            'privacy' => ['site.privacy'],
            'terms' => ['site.terms'],
        ];
    }

    #[DataProvider('publicPages')]
    public function test_every_call_link_dials_the_indian_number(string $route): void
    {
        $html = (string) $this->get(route($route))->assertOk()->getContent();

        preg_match_all('/href="(tel:[^"]*)"/', $html, $matches);

        $this->assertNotEmpty($matches[1]);
        $this->assertSame(['tel:+918055000414'], array_values(array_unique($matches[1])));
    }

    #[DataProvider('publicPages')]
    public function test_local_business_schema_is_valid(string $route): void
    {
        $schema = $this->schema($route);

        $this->assertSame('https://schema.org', $schema['@context'] ?? null);
        $this->assertSame('LocalBusiness', $schema['@type']);
        $this->assertSame('KHADAVLI DIGITAL HUB', $schema['name']);
        $this->assertSame('+918055000414', $schema['telephone']);
    }

    public function test_schema_address_comes_from_settings(): void
    {
        // Never invent an address: nothing beyond the country until the owner fills it in.
        $this->assertSame(['@type' => 'PostalAddress', 'addressCountry' => 'IN'], $this->schema('home')['address']);

        $this->saveBusiness(['address' => 'Test Building </script>', 'city' => 'Test Town', 'state' => 'Test State', 'pincode' => '999999']);

        $this->assertSame([
            '@type' => 'PostalAddress',
            'streetAddress' => 'Test Building </script>',
            'addressLocality' => 'Test Town',
            'addressRegion' => 'Test State',
            'postalCode' => '999999',
            'addressCountry' => 'IN',
        ], $this->schema('home')['address']);
    }

    public function test_no_call_link_or_schema_phone_without_a_number(): void
    {
        $this->saveBusiness(['phone' => '']);

        $this->get(route('home'))->assertOk()->assertDontSee('href="tel:', false);
        $this->assertArrayNotHasKey('telephone', $this->schema('home'));
    }

    /** @param array<string, string> $values */
    private function saveBusiness(array $values): void
    {
        app(SettingsService::class)->setMany(
            collect($values)->mapWithKeys(fn (string $value, string $key): array => ["business.$key" => $value])->all(),
        );
    }

    /** @return array<string, mixed> */
    private function schema(string $route): array
    {
        $html = (string) $this->get(route($route))->assertOk()->getContent();

        $this->assertSame(1, preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $match));

        return json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
    }
}

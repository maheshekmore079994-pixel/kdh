<?php

namespace Tests\Feature\Configuration;

use App\Models\Service;
use App\Models\ServiceVariant;
use App\Models\Unit;
use Database\Seeders\ConfigurationSeeder;
use Database\Seeders\RateCardSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RateCardSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_rate_card_import_is_idempotent_and_contains_all_40_price_points(): void
    {
        $this->seed(ConfigurationSeeder::class);
        $this->seed(RateCardSeeder::class);
        $this->seed(RateCardSeeder::class);

        $rateCardServices = Service::query()
            ->where('code', 'like', 'KDH-RC-%')
            ->get();

        $this->assertCount(31, $rateCardServices);

        $directPricePoints = $rateCardServices->whereNotNull('default_price')->count();
        $variantPricePoints = ServiceVariant::query()
            ->whereIn('service_id', $rateCardServices->pluck('id'))
            ->where('is_active', true)
            ->count();

        $this->assertSame(40, $directPricePoints + $variantPricePoints);
    }

    public function test_rate_card_import_sets_exact_sample_prices_and_variants(): void
    {
        $this->seed(ConfigurationSeeder::class);
        $this->seed(RateCardSeeder::class);

        $this->assertSame('3.00', Service::query()->where('code', 'KDH-RC-001')->firstOrFail()->default_price);
        $this->assertSame('5.00', Service::query()->where('code', 'KDH-RC-004')->firstOrFail()->default_price);
        $this->assertSame('70.00', Service::query()->where('code', 'KDH-RC-005')->firstOrFail()->default_price);
        $this->assertSame('1200.00', Service::query()->where('code', 'KDH-RC-016')->firstOrFail()->default_price);
        $this->assertSame('300.00', Service::query()->where('code', 'KDH-RC-036')->firstOrFail()->default_price);
        $this->assertSame('200.00', Service::query()->where('code', 'KDH-RC-040')->firstOrFail()->default_price);

        $lamination = Service::query()->where('code', 'KDH-RC-009')->firstOrFail();
        $this->assertSame([
            'A4' => '25.00',
            'ID Card' => '15.00',
            'Legal' => '30.00',
            'A3' => '40.00',
            'Aadhaar (Photo Paper)' => '60.00',
        ], $lamination->variants()->pluck('unit_price', 'name')->all());

        $formFilling = Service::query()->where('code', 'KDH-RC-017')->firstOrFail();
        $this->assertSame([
            'Without document upload' => '100.00',
            'Including document upload' => '150.00',
        ], $formFilling->variants()->pluck('unit_price', 'name')->all());

        $ayushman = Service::query()->where('code', 'KDH-RC-027')->firstOrFail();
        $this->assertSame([
            'With Smart Card' => '150.00',
            'With Lamination' => '100.00',
        ], $ayushman->variants()->pluck('unit_price', 'name')->all());
    }

    public function test_rate_card_unit_abbreviations_fit_the_mysql_schema(): void
    {
        $this->seed(ConfigurationSeeder::class);
        $this->seed(RateCardSeeder::class);

        $this->assertSame(
            [],
            Unit::query()
                ->pluck('abbreviation')
                ->filter(fn (string $abbreviation) => mb_strlen($abbreviation) > 10)
                ->values()
                ->all(),
        );

        $this->assertSame('app', Service::query()->where('code', 'KDH-RC-039')->firstOrFail()->unit);
        $this->assertSame('app', Service::query()->where('code', 'KDH-RC-040')->firstOrFail()->unit);
    }

    public function test_new_rate_card_only_services_are_not_exposed_on_public_website(): void
    {
        $this->seed(ConfigurationSeeder::class);
        $this->seed(RateCardSeeder::class);

        $this->assertTrue(Service::query()->where('code', 'KDH-RC-001')->firstOrFail()->show_on_website);
        $this->assertFalse(Service::query()->where('code', 'KDH-RC-014')->firstOrFail()->show_on_website);
        $this->assertFalse(Service::query()->where('code', 'KDH-RC-036')->firstOrFail()->show_on_website);
    }
}

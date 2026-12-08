<?php

namespace Tests\Feature\Configuration;

use App\Livewire\Configuration\Catalogue;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceVariant;
use App\Models\User;
use Database\Seeders\ConfigurationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CatalogueTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ConfigurationSeeder::class);
        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    }

    public function test_admin_can_update_base_price_without_opening_full_service_form(): void
    {
        $service = Service::query()->firstOrFail();
        $service->update(['default_price' => null]);

        Livewire::test(Catalogue::class)
            ->call('editPrice', $service->id)
            ->set('priceValue', '12.50')
            ->call('savePrice')
            ->assertHasNoErrors();

        $this->assertSame('12.50', $service->fresh()->default_price);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'catalogue.service.price.updated',
            'auditable_id' => $service->id,
        ]);
    }

    public function test_admin_can_toggle_pos_and_website_visibility_from_catalogue(): void
    {
        $service = Service::query()->firstOrFail();
        $service->update(['is_active' => true, 'show_on_website' => true]);

        $component = Livewire::test(Catalogue::class)
            ->call('toggleServiceActive', $service->id)
            ->call('toggleServiceWebsite', $service->id);

        $component->assertHasNoErrors();

        $fresh = $service->fresh();
        $this->assertFalse($fresh->is_active);
        $this->assertFalse($fresh->show_on_website);
    }

    public function test_manual_price_filter_only_shows_services_without_base_price_or_variants(): void
    {
        $category = ServiceCategory::query()->firstOrFail();

        $manual = Service::factory()->create([
            'service_category_id' => $category->id,
            'name' => 'Manual price test',
            'default_price' => null,
        ]);

        $priced = Service::factory()->create([
            'service_category_id' => $category->id,
            'name' => 'Priced test',
            'default_price' => '25.00',
        ]);

        $withVariant = Service::factory()->create([
            'service_category_id' => $category->id,
            'name' => 'Variant test',
            'default_price' => null,
        ]);
        ServiceVariant::factory()->create([
            'service_id' => $withVariant->id,
            'name' => 'A4',
            'unit_price' => '30.00',
        ]);

        Livewire::test(Catalogue::class)
            ->set('categoryId', $category->id)
            ->set('priceFilter', 'manual')
            ->assertSee('Manual price test')
            ->assertDontSee('Priced test')
            ->assertDontSee('Variant test');

        $this->assertNull($manual->default_price);
        $this->assertSame('25.00', $priced->default_price);
    }

    public function test_admin_can_hide_and_restore_price_variant_from_billing(): void
    {
        $variant = ServiceVariant::factory()->create(['is_active' => true]);

        $component = Livewire::test(Catalogue::class)
            ->call('toggleVariantActive', $variant->id);

        $this->assertFalse($variant->fresh()->is_active);

        $component->call('toggleVariantActive', $variant->id);
        $this->assertTrue($variant->fresh()->is_active);
    }
}

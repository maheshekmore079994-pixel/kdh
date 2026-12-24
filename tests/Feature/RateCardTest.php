<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Livewire\Configuration\Website;
use App\Livewire\RateCard;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceVariant;
use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RateCardTest extends TestCase
{
    use RefreshDatabase;

    private ServiceCategory $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->category = ServiceCategory::factory()->create(['name' => 'Test Xerox', 'show_on_website' => true]);
        $priced = Service::factory()->create(['service_category_id' => $this->category->id, 'name' => 'Test Lamination', 'default_price' => '25.00', 'unit' => 'pcs', 'show_on_website' => true]);
        ServiceVariant::factory()->create(['service_id' => $priced->id, 'name' => 'Test A3 size', 'unit_price' => '40.00']);
        Service::factory()->create(['service_category_id' => $this->category->id, 'name' => 'Test Unpriced Typing', 'default_price' => null, 'show_on_website' => true]);
        Service::factory()->create(['service_category_id' => $this->category->id, 'name' => 'Test Inactive', 'is_active' => false]);
    }

    public function test_any_signed_in_user_can_read_and_search_the_rate_card(): void
    {
        $operator = User::factory()->operator([Permission::Jobs])->create();

        Livewire::actingAs($operator)->test(RateCard::class)
            ->assertSee('Test Lamination')->assertSee('₹25.00')->assertSee('Test A3 size')->assertSee('₹40.00')
            ->assertSee('Test Unpriced Typing')->assertSee('Price at counter')->assertDontSee('Test Inactive')
            ->set('search', 'typing')->assertSee('Test Unpriced Typing')->assertDontSee('Test Lamination')
            ->set('search', 'zzz-nothing')->assertSee('No service matches');

        $this->actingAs($operator)->get(route('rate-card'))->assertOk();
        $this->get(route('print.rate-card'))->assertOk()->assertSee('Rate card')->assertSee('Test Lamination')->assertSee('Ask at counter')->assertDontSee('Test Inactive');
        $this->post(route('logout'));
        $this->get(route('rate-card'))->assertRedirect(route('login'));
    }

    public function test_website_prices_are_hidden_by_default_and_shown_when_enabled(): void
    {
        $this->get(route('site.services'))->assertOk()->assertSee('Test Lamination')->assertDontSee('₹25.00')->assertDontSee('Test A3 size');

        Livewire::actingAs(User::factory()->admin()->create())->test(Website::class)
            ->set('form.show_prices', true)->call('save')->assertHasNoErrors();

        $this->assertTrue((bool) app(SettingsService::class)->get('website.show_prices'));
        $this->get(route('site.services'))->assertOk()->assertSee('₹25.00')->assertSee('Test A3 size')->assertSee('₹40.00')->assertSee('price at counter');
    }
}

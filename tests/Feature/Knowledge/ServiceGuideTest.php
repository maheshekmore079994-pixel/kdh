<?php

namespace Tests\Feature\Knowledge;

use App\Enums\Permission;
use App\Enums\ServiceGuideStatus;
use App\Livewire\Billing\Pos;
use App\Livewire\Knowledge\Index;
use App\Models\Service;
use App\Models\ServiceGuide;
use App\Models\ServiceVariant;
use App\Models\User;
use Database\Seeders\RateCardSeeder;
use Database\Seeders\ServiceGuideSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ServiceGuideTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_operator_can_search_published_guides_by_alias_keyword_and_document(): void
    {
        $operator = User::factory()->operator()->create();
        $published = ServiceGuide::factory()->published()->create([
            'title' => 'Maharashtra Farmer Service',
            'aliases' => ['Farmer ID', 'शेतकरी ओळखपत्र'],
            'search_keywords' => ['AgriStack'],
            'documents_required' => ['Aadhaar card', '7/12 extract'],
            'official_links' => [['label' => 'Official Farmer Portal', 'url' => 'https://agristack.gov.in/']],
            'source_urls' => ['https://agristack.gov.in/'],
        ]);
        ServiceGuide::factory()->create(['title' => 'Hidden draft guide']);

        $this->actingAs($operator)->get(route('knowledge.index'))->assertOk()->assertSee('Service Help');

        foreach (['Farmer ID', 'AgriStack', '7/12'] as $term) {
            Livewire::actingAs($operator)
                ->test(Index::class)
                ->set('search', $term)
                ->assertSee($published->title)
                ->assertDontSee('Hidden draft guide');
        }
    }

    public function test_operator_is_read_only_and_cannot_access_unpublished_guide(): void
    {
        $operator = User::factory()->operator([Permission::Billing])->create();
        $draft = ServiceGuide::factory()->create();

        Livewire::actingAs($operator)
            ->test(Index::class)
            ->call('create')
            ->assertForbidden();

        Livewire::actingAs($operator)
            ->test(Index::class)
            ->call('selectGuide', $draft->id)
            ->assertNotFound();
    }

    public function test_settings_user_can_create_edit_and_delete_an_unpublished_guide_with_audit_logs(): void
    {
        $manager = User::factory()->operator([Permission::Settings])->create();

        $component = Livewire::actingAs($manager)
            ->test(Index::class)
            ->call('create')
            ->set('title', 'Test citizen service')
            ->set('aliasesText', "Citizen help\nCommon name")
            ->set('keywordsText', 'certificate')
            ->set('category', 'Certificates')
            ->set('stateScope', 'Maharashtra')
            ->set('summary', 'A concise factual guide.')
            ->set('documentsText', "Aadhaar card\nAddress proof")
            ->set('officialLinksText', 'Official portal | https://service.maharashtra.gov.in/')
            ->set('sourceUrlsText', 'https://service.maharashtra.gov.in/help')
            ->call('save')
            ->assertHasNoErrors();

        $guide = ServiceGuide::query()->where('title', 'Test citizen service')->firstOrFail();
        $this->assertSame(ServiceGuideStatus::Draft, $guide->verification_status);
        $this->assertFalse($guide->is_active);
        $this->assertDatabaseHas('audit_logs', ['action' => 'service-guide.created', 'auditable_id' => $guide->id]);

        $component
            ->call('edit', $guide->id)
            ->set('summary', 'Updated concise factual guide.')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Updated concise factual guide.', $guide->fresh()->summary);
        $this->assertDatabaseHas('audit_logs', ['action' => 'service-guide.updated', 'auditable_id' => $guide->id]);

        $component->call('delete', $guide->id)->assertHasNoErrors();
        $this->assertModelMissing($guide);
        $this->assertDatabaseHas('audit_logs', ['action' => 'service-guide.deleted', 'auditable_id' => $guide->id]);
    }

    public function test_admin_can_verify_and_publish_only_sourced_guides(): void
    {
        $admin = User::factory()->admin()->create();
        $guide = ServiceGuide::factory()->create();
        $unsourced = ServiceGuide::factory()->create([
            'official_links' => [],
            'source_urls' => [],
        ]);

        Livewire::actingAs($admin)
            ->test(Index::class)
            ->call('verify', $guide->id)
            ->call('togglePublished', $guide->id)
            ->call('verify', $unsourced->id)
            ->call('togglePublished', $unsourced->id);

        $guide->refresh();
        $this->assertSame(ServiceGuideStatus::Verified, $guide->verification_status);
        $this->assertTrue($guide->is_active);
        $this->assertNotNull($guide->last_verified_at);
        $this->assertSame($admin->id, $guide->verified_by);
        $this->assertFalse($unsourced->fresh()->is_active);
        $this->assertDatabaseHas('audit_logs', ['action' => 'service-guide.verified', 'auditable_id' => $guide->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'service-guide.publication.updated', 'auditable_id' => $guide->id]);
    }

    public function test_needs_review_guide_must_be_reverified_before_it_can_be_republished(): void
    {
        $admin = User::factory()->admin()->create();
        $guide = ServiceGuide::factory()->published()->create();

        $component = Livewire::actingAs($admin)
            ->test(Index::class)
            ->call('edit', $guide->id)
            ->set('summary', 'Changed factual summary requiring review.')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(ServiceGuideStatus::NeedsReview, $guide->fresh()->verification_status);
        $this->assertTrue($guide->fresh()->is_active);

        $component->call('togglePublished', $guide->id);
        $this->assertFalse($guide->fresh()->is_active);

        $component->call('togglePublished', $guide->id);
        $this->assertFalse($guide->fresh()->is_active);
        $this->assertSame(ServiceGuideStatus::NeedsReview, $guide->fresh()->verification_status);

        $component->call('verify', $guide->id);
        $this->assertSame(ServiceGuideStatus::Verified, $guide->fresh()->verification_status);

        $component->call('togglePublished', $guide->id);
        $this->assertTrue($guide->fresh()->is_active);
    }

    public function test_official_links_and_linked_kdh_price_render_and_billing_link_prefills_pos(): void
    {
        $operator = User::factory()->operator([Permission::Billing])->create();
        $service = Service::factory()->priced('125.00')->create(['name' => 'Linked KDH Service']);
        ServiceGuide::factory()->published()->create([
            'service_id' => $service->id,
            'title' => 'Linked citizen guide',
            'official_links' => [['label' => 'Open department portal', 'url' => 'https://department.gov.in/apply']],
            'source_urls' => ['https://department.gov.in/help'],
        ]);

        $this->actingAs($operator)
            ->get(route('knowledge.index'))
            ->assertOk()
            ->assertSee('Open official portal')
            ->assertSee('https://department.gov.in/apply', false)
            ->assertSee('Linked KDH Service')
            ->assertSee('125.00')
            ->assertSee('Add to bill');

        $this->actingAs($operator)
            ->get(route('pos', ['service' => $service->id]))
            ->assertOk()
            ->assertSee('Linked KDH Service');
    }

    public function test_variant_only_service_requires_an_explicit_active_variant_for_pos_prefill(): void
    {
        $operator = User::factory()->operator([Permission::Billing])->create();
        $service = Service::factory()->create([
            'name' => 'Ayushman Variant Service',
            'default_price' => null,
        ]);
        $smartCard = ServiceVariant::factory()->create([
            'service_id' => $service->id,
            'name' => 'Smart Card',
            'unit_price' => '150.00',
            'is_active' => true,
        ]);
        $inactive = ServiceVariant::factory()->create([
            'service_id' => $service->id,
            'name' => 'Inactive Card',
            'unit_price' => '90.00',
            'is_active' => false,
        ]);
        $foreignVariant = ServiceVariant::factory()->create([
            'name' => 'Foreign Variant',
            'unit_price' => '999.00',
            'is_active' => true,
        ]);
        ServiceGuide::factory()->published()->create([
            'service_id' => $service->id,
            'title' => 'Ayushman variant guide',
        ]);

        $this->actingAs($operator)
            ->get(route('knowledge.index'))
            ->assertOk()
            ->assertSee('Add Smart Card to bill')
            ->assertDontSee('Add Inactive Card to bill')
            ->assertSee(route('pos', ['service' => $service->id, 'variant' => $smartCard->id]));

        Livewire::actingAs($operator)
            ->withQueryParams(['service' => $service->id, 'variant' => $smartCard->id])
            ->test(Pos::class)
            ->assertSet('lines.0.service_id', $service->id)
            ->assertSet('lines.0.service_variant_id', $smartCard->id)
            ->assertSet('lines.0.unit_price', '150.00');

        Livewire::actingAs($operator)
            ->withQueryParams(['service' => $service->id])
            ->test(Pos::class)
            ->assertSet('lines', []);

        Livewire::actingAs($operator)
            ->withQueryParams(['service' => $service->id, 'variant' => $inactive->id])
            ->test(Pos::class)
            ->assertSet('lines', []);

        Livewire::actingAs($operator)
            ->withQueryParams(['service' => $service->id, 'variant' => $foreignVariant->id])
            ->test(Pos::class)
            ->assertSet('lines', []);
    }

    public function test_guest_cannot_open_service_help(): void
    {
        $this->get(route('knowledge.index'))->assertRedirect(route('login'));
    }

    public function test_curated_seed_is_idempotent_and_links_existing_rate_card_services(): void
    {
        $this->seed([RateCardSeeder::class, ServiceGuideSeeder::class]);
        $count = ServiceGuide::query()->count();

        $this->assertGreaterThanOrEqual(30, $count);
        $this->assertDatabaseHas('service_guides', [
            'slug' => 'udyam-registration-msme',
            'verification_status' => ServiceGuideStatus::Verified->value,
            'official_fee' => '0.00',
        ]);
        $this->assertDatabaseHas('service_guides', [
            'slug' => 'ration-card-maharashtra-rcms',
            'verification_status' => ServiceGuideStatus::NeedsReview->value,
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('service_guides', [
            'slug' => 'maharashtra-7-12-and-8a-land-records',
            'verification_status' => ServiceGuideStatus::Verified->value,
            'is_active' => true,
        ]);
        $this->assertSame(
            'KDH-RC-024',
            ServiceGuide::query()->where('slug', 'maharashtra-7-12-and-8a-land-records')->firstOrFail()->service?->code,
        );
        $this->assertNull(
            ServiceGuide::query()->where('slug', 'instant-e-pan-new-individual-applicant')->firstOrFail()->service_id,
        );

        $this->seed(ServiceGuideSeeder::class);
        $this->assertSame($count, ServiceGuide::query()->count());
    }
}

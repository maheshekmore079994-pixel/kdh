<?php

namespace Tests\Feature\Tools;

use App\Livewire\Tools\PrintCalculator;
use App\Models\AuditLog;
use App\Models\PrintCostProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PrintCalculatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_requires_the_reports_permission(): void
    {
        $this->get(route('tools.calculator'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->operator([])->create())->get(route('tools.calculator'))->assertForbidden();
        $this->actingAs(User::factory()->operator(['reports'])->create())->get(route('tools.calculator'))
            ->assertOk()->assertSee('No cost profiles yet')->assertDontSee('Create profile');
    }

    public function test_only_settings_users_manage_profiles_and_changes_are_audited(): void
    {
        $operator = User::factory()->operator(['reports'])->create();
        Livewire::actingAs($operator)->test(PrintCalculator::class)
            ->set('name', 'A4 laser')->call('saveProfile')->assertForbidden();
        $this->assertDatabaseCount('print_cost_profiles', 0);

        $admin = User::factory()->admin()->create();
        Livewire::actingAs($admin)->test(PrintCalculator::class)
            ->call('createProfile')
            ->set('name', '')
            ->call('saveProfile')->assertHasErrors(['name'])
            ->set('name', 'A4 laser')
            ->set('paper', '0.75')
            ->set('ink', '0.5')
            ->set('maintenance', 'abc')
            ->call('saveProfile')->assertHasErrors(['maintenance'])
            ->set('maintenance', '')
            ->call('saveProfile')->assertHasNoErrors();

        $profile = PrintCostProfile::query()->firstOrFail();
        $this->assertSame('0.7500', $profile->paper_cost_per_sheet);
        $this->assertSame('0.5000', $profile->ink_cost_per_page);
        $this->assertNull($profile->maintenance_per_page);
        $this->assertSame(1, AuditLog::query()->where('action', 'print_profile.created')->count());
    }

    public function test_estimate_rounds_money_and_counts_sheets_for_double_sided_jobs(): void
    {
        $admin = User::factory()->admin()->create();
        $profile = PrintCostProfile::query()->create(['name' => 'A4 laser', 'paper_cost_per_sheet' => '0.7500', 'ink_cost_per_page' => '0.5000', 'maintenance_per_page' => null, 'other_cost_per_page' => '0.0033', 'is_active' => true]);

        $component = Livewire::actingAs($admin)->test(PrintCalculator::class)
            ->set('profileId', $profile->id)
            ->set('pages', '3')
            ->set('copies', '2')
            ->set('sides', '2')
            ->set('charge', '10');

        // 6 pages on 3 sheets: paper 2.25 + per-page (0.5 + 0.0033) × 6 = 3.0198 → cost 5.27, margin 4.73 (47.3%)
        $estimate = $component->viewData('estimate');
        $this->assertSame(6, $estimate['total_pages']);
        $this->assertSame(3, $estimate['sheets']);
        $this->assertSame('2.25', $estimate['paper_cost']);
        $this->assertSame('3.02', $estimate['page_costs']);
        $this->assertSame('5.27', $estimate['cost']);
        $this->assertSame('0.88', $estimate['cost_per_page']);
        $this->assertSame('4.73', $estimate['margin']);
        $this->assertSame('47.3', $estimate['margin_pct']);
        $component->assertSee('₹5.27')->assertSee('47.3%');

        // Single-sided odd pages: 5 pages → 5 sheets; no charge → no margin line.
        $component->set('pages', '5')->set('copies', '1')->set('sides', '1')->set('charge', '');
        $estimate = $component->viewData('estimate');
        $this->assertSame(5, $estimate['sheets']);
        $this->assertNull($estimate['margin']);
    }
}

<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Livewire\CommandPalette;
use App\Livewire\Customers\Index;
use App\Models\Customer;
use App\Models\User;
use App\Services\InvoiceService;
use App\Services\JobService;
use Database\Seeders\ConfigurationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CommandPaletteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ConfigurationSeeder::class);
    }

    public function test_mobile_number_finds_customer_with_dues_jobs_and_bills(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $customer = Customer::factory()->create(['name' => 'Palette Customer', 'mobile' => '9999900001']);
        $invoice = app(InvoiceService::class)->create(['customer_id' => $customer->id], [['type' => 'service', 'description' => 'Typing', 'quantity' => 1, 'unit_price' => '75']]);
        $job = app(JobService::class)->create(['customer_id' => $customer->id, 'title' => 'Aadhaar update', 'quantity' => 1, 'unit_price' => '50']);

        Livewire::test(CommandPalette::class)
            ->set('q', '9999900001')
            ->assertSee('Palette Customer')
            ->assertSee('₹75.00')
            ->assertSee($job->job_number)
            ->assertSee($invoice->invoice_number)
            ->assertDontSee('Add new customer');
    }

    public function test_unknown_mobile_offers_to_add_customer(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(CommandPalette::class)
            ->set('q', '98765 43210')
            ->assertSee('Add new customer with mobile 9876543210')
            ->assertSee('customers?new=1&amp;mobile=9876543210', false);
    }

    public function test_pages_are_filtered_by_permission(): void
    {
        $this->actingAs(User::factory()->operator([Permission::Jobs])->create());

        Livewire::test(CommandPalette::class)
            ->set('q', 'users')
            ->assertDontSee(route('users.index'), false)
            ->set('q', 'jobs')
            ->assertSee(route('jobs.index'), false);
    }

    public function test_customers_index_prefills_mobile_from_query(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('customers.index', ['new' => 1, 'mobile' => '9876543210']))->assertOk();

        Livewire::withQueryParams(['new' => 1, 'mobile' => '9876543210'])
            ->test(Index::class)
            ->assertSet('mobile', '9876543210');
    }
}

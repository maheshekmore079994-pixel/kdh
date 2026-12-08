<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\Customer;
use App\Models\ExpenseCategory;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Services\ExpenseService;
use App\Services\InvoiceService;
use App\Services\PaymentService;
use Database\Seeders\ConfigurationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard(): void
    {
        $this->seed(ConfigurationSeeder::class);
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get(route('dashboard'));
        $response->assertOk();
    }

    public function test_billing_operator_gets_counter_dashboard_without_jobs_expenses_or_admin_totals(): void
    {
        $this->seed(ConfigurationSeeder::class);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $customer = Customer::factory()->create();
        $cash = PaymentMethod::query()->where('code', 'cash')->firstOrFail();
        $upi = PaymentMethod::query()->where('code', 'upi')->firstOrFail();

        $invoice = app(InvoiceService::class)->create(
            ['customer_id' => $customer->id],
            [['type' => 'service', 'description' => 'Counter test', 'quantity' => 1, 'unit_price' => '200']],
        );

        app(PaymentService::class)->record($invoice, '120', $cash->id);
        app(PaymentService::class)->record($invoice, '80', $upi->id);

        app(ExpenseService::class)->create([
            'expense_date' => now()->toDateString(),
            'expense_category_id' => ExpenseCategory::query()->firstOrFail()->id,
            'description' => 'Private admin expense',
            'amount' => '50',
            'payment_method_id' => $cash->id,
        ]);

        $operator = User::factory()->operator([Permission::Billing])->create();

        $this->actingAs($operator)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Counter summary')
            ->assertSee('Cash received')
            ->assertSee('₹120.00')
            ->assertSee('UPI received')
            ->assertSee('₹80.00')
            ->assertSee('Recent billing')
            ->assertDontSee('Private admin expense')
            ->assertDontSee('Business totals')
            ->assertDontSee('Jobs pending')
            ->assertDontSee('Add expense');
    }

    public function test_jobs_operator_sees_job_workflow_without_financial_dashboard(): void
    {
        $this->seed(ConfigurationSeeder::class);
        $operator = User::factory()->operator([Permission::Jobs, Permission::Customers])->create();

        $this->actingAs($operator)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('New job')
            ->assertSee('Jobs')
            ->assertSee('Ready for pickup')
            ->assertDontSee('Counter summary')
            ->assertDontSee('Cash received')
            ->assertDontSee('Recent billing');
    }

    public function test_admin_keeps_full_business_dashboard(): void
    {
        $this->seed(ConfigurationSeeder::class);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Counter summary')
            ->assertSee('Business totals')
            ->assertSee('Expenses')
            ->assertSee('Profit estimate')
            ->assertSee('Jobs');
    }
}

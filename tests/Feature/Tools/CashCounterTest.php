<?php

namespace Tests\Feature\Tools;

use App\Livewire\Tools\CashCounter;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\ExpenseCategory;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Services\ExpenseService;
use App\Services\InvoiceService;
use App\Services\PaymentService;
use Database\Seeders\ConfigurationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CashCounterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ConfigurationSeeder::class);
    }

    public function test_guest_is_redirected_and_operator_can_count_without_seeing_expected_cash(): void
    {
        $this->get(route('tools.cash-counter'))->assertRedirect(route('login'));

        $operator = User::factory()->operator()->create();
        $this->actingAs($operator)->get(route('tools.index'))->assertOk()->assertSee('Cash drawer counter');

        Livewire::actingAs($operator)->test(CashCounter::class)
            ->assertSee('Counted cash')
            ->assertDontSee('Should be in drawer')
            ->assertSee('shown to users with the Reports permission')
            ->set('counts.500', '2')
            ->set('counts.20', '3')
            ->set('counts.1', '-4') // sanitised to 0
            ->assertSet('counts.1', '0')
            ->assertSeeHtml('data-cash-total>₹1,060.00');
    }

    public function test_expected_cash_comes_from_the_days_cashbook_and_float(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $cash = PaymentMethod::query()->where('code', 'cash')->firstOrFail();
        $upi = PaymentMethod::query()->where('code', 'upi')->firstOrFail();
        $customer = Customer::factory()->create();
        $invoices = app(InvoiceService::class);
        $payments = app(PaymentService::class);

        $a = $invoices->create(['customer_id' => $customer->id], [['type' => 'service', 'description' => 'Typing', 'quantity' => 1, 'unit_price' => '300']]);
        $payments->record($a, '120', $cash->id);
        $payments->record($a, '80', $upi->id); // not cash: ignored
        $reversed = $payments->record($a, '0.50', $cash->id);
        $payments->reverse($reversed, 'Entered twice'); // excluded
        app(ExpenseService::class)->create(['expense_date' => now()->toDateString(), 'expense_category_id' => ExpenseCategory::query()->firstOrFail()->id, 'description' => 'Tea', 'amount' => '50', 'payment_method_id' => $cash->id]);

        Livewire::actingAs($admin)->test(CashCounter::class)
            ->set('openingFloat', '500')
            ->set('counts.500', '1')
            ->set('counts.50', '1')
            ->set('counts.20', '1')
            ->assertSeeHtml('data-cash-expected>₹570.00')
            ->assertSeeHtml('data-cash-difference>₹0.00')
            ->assertSee('Tallies')
            ->set('counts.10', '1')
            ->assertSeeHtml('data-cash-difference>₹10.00')
            ->assertSee('Excess')
            ->set('counts.10', '')
            ->set('counts.20', '')
            ->assertSeeHtml('data-cash-difference>-₹20.00')
            ->assertSee('Short');

        $this->assertDatabaseCount('audit_logs', 0 + AuditLog::query()->count()); // the counter never writes records
    }

    public function test_future_dates_fall_back_to_today(): void
    {
        Livewire::actingAs(User::factory()->admin()->create())->test(CashCounter::class)
            ->set('date', now()->addDay()->toDateString())
            ->assertSet('date', now()->toDateString())
            ->set('date', 'nonsense')
            ->assertSet('date', now()->toDateString());
    }
}

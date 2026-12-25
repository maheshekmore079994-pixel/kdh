<?php

namespace Tests\Feature\Tools;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DateCalculatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected(): void
    {
        $this->get(route('tools.date-calculator'))->assertRedirect(route('login'));
    }

    public function test_operator_can_use_the_calculator(): void
    {
        $operator = User::factory()->operator()->create();

        $this->actingAs($operator)->get(route('tools.index'))
            ->assertOk()
            ->assertSee('Age &amp; date calculator', false)
            ->assertSee(route('tools.date-calculator'), false);

        $this->actingAs($operator)->get(route('tools.date-calculator'))
            ->assertOk()
            ->assertSee('x-data="dateCalculator"', false)
            ->assertSee('data-date-dob', false)
            ->assertSee('data-date-age', false)
            ->assertSee('Age as on a date')
            ->assertSee('Days between two dates')
            ->assertSee('Add or subtract time')
            ->assertSee('Minimum-age cut-off')
            ->assertSee('Next voter qualifying date');
    }
}

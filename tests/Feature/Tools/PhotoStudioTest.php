<?php

namespace Tests\Feature\Tools;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PhotoStudioTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_from_operator_tools(): void
    {
        $this->get(route('tools.index'))->assertRedirect(route('login'));
        $this->get(route('tools.photo-studio'))->assertRedirect(route('login'));
    }

    public function test_active_operator_without_module_permissions_can_use_operator_tools(): void
    {
        $operator = User::factory()->operator()->create();

        $this->actingAs($operator)->get(route('tools.index'))
            ->assertOk()
            ->assertSee('Operator Tools')
            ->assertSee('Photo Print Studio');

        $this->actingAs($operator)->get(route('tools.photo-studio'))
            ->assertOk()
            ->assertSee('Auto Pack')
            ->assertSee('Mixed Rows / Custom Sheet')
            ->assertSee('Photo size')
            ->assertSee('Custom size')
            ->assertSee('data-photo-size="auto"', false)
            ->assertSee('data-photo-size="row"', false)
            ->assertSee('Swap width / height')
            ->assertSee('Fit page')
            ->assertSee('x-ref="previewViewport"', false)
            ->assertSee('Daily Photo Sheet')
            ->assertSee('10 passport, 21 PAN and 24 stamp-size photos');
    }

    public function test_inactive_operator_cannot_open_photo_studio(): void
    {
        $operator = User::factory()->operator()->inactive()->create();

        $this->actingAs($operator)->get(route('tools.photo-studio'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_photo_studio_uses_browser_local_inputs_and_has_no_livewire_upload_binding(): void
    {
        Storage::fake('local');
        $operator = User::factory()->operator()->create();
        $before = Storage::disk('local')->allFiles();

        $response = $this->actingAs($operator)->get(route('tools.photo-studio'));

        $response->assertOk()
            ->assertSee('data-photo-input', false)
            ->assertSee('type="file"', false)
            ->assertSee('no upload or recompression')
            ->assertDontSee('wire:model="photo', false)
            ->assertDontSee('wire:model.live="photo', false);
        $this->assertSame($before, Storage::disk('local')->allFiles());
        $this->assertDatabaseCount('users', 1);
    }

    public function test_print_markup_declares_physical_a4_pages_and_hides_application_chrome(): void
    {
        $operator = User::factory()->operator()->create();

        $this->actingAs($operator)->get(route('tools.photo-studio'))
            ->assertOk()
            ->assertSee('x-text="pageRule"', false)
            ->assertSee('@media print', false)
            ->assertSee('body.photo-studio-printing > :not(.photo-studio-print)', false)
            ->assertSee('.photo-print-page { position: relative', false)
            ->assertDontSee('class="photo-studio-print hidden"', false)
            ->assertSee('.photo-studio-screen { display: none !important; }', false)
            ->assertSee('100% / Actual size')
            ->assertSee('do not use Fit to page')
            ->assertSee('Quality-safe printing')
            ->assertSee('300 DPI or higher is recommended');
    }
}

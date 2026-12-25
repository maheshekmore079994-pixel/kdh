<?php

namespace Tests\Feature\Tools;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PdfToolkitTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_and_inactive_users_are_redirected(): void
    {
        $this->get(route('tools.pdf-toolkit'))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->operator()->inactive()->create())
            ->get(route('tools.pdf-toolkit'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_operator_without_module_permissions_can_use_the_toolkit(): void
    {
        $operator = User::factory()->operator()->create();

        $this->actingAs($operator)->get(route('tools.index'))
            ->assertOk()
            ->assertSee('PDF Toolkit')
            ->assertSee(route('tools.pdf-toolkit'), false);

        $this->actingAs($operator)->get(route('tools.pdf-toolkit'))
            ->assertOk()
            ->assertSee('data-tool-layout', false)
            ->assertSee('Back to Operator Tools')
            ->assertSee('Private · browser only')
            ->assertSee('Add PDF or images')
            ->assertSee('Generate PDF')
            ->assertSee('Encrypted PDFs are not supported')
            ->assertSee('20 files · 50 MB total · 200 output pages')
            ->assertDontSee('New bill (POS)');
    }

    public function test_files_stay_in_the_browser_with_no_livewire_upload_binding(): void
    {
        $this->actingAs(User::factory()->operator()->create())->get(route('tools.pdf-toolkit'))
            ->assertOk()
            ->assertSee('x-data="pdfToolkit"', false)
            ->assertSee('wire:ignore', false)
            ->assertSee('type="file"', false)
            ->assertSee('Files are processed locally')
            ->assertDontSee('wire:model="file', false)
            ->assertDontSee('wire:model.live="file', false);
    }
}

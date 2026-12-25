<?php

namespace Tests\Feature\Tools;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PdfCompressorTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected(): void
    {
        $this->get(route('tools.pdf-compressor'))->assertRedirect(route('login'));
    }

    public function test_operator_can_open_the_compressor_from_operator_tools(): void
    {
        $operator = User::factory()->operator()->create();

        $this->actingAs($operator)->get(route('tools.index'))
            ->assertOk()
            ->assertSee('PDF Compressor')
            ->assertSee(route('tools.pdf-compressor'), false);

        $this->actingAs($operator)->get(route('tools.pdf-compressor'))
            ->assertOk()
            ->assertSee('data-tool-layout', false)
            ->assertSee('x-data="pdfCompressor"', false)
            ->assertSee('data-pdf-compress-input', false)
            ->assertSee('data-pdf-compress-run', false)
            ->assertSee('data-pdf-compress-download', false)
            ->assertSee('Size limit of the portal')
            ->assertSee('Convert to black &amp; white', false)
            ->assertSee('Password-protected PDFs are not supported')
            ->assertDontSee('wire:model="file', false);
    }

    public function test_inactive_operator_is_denied(): void
    {
        $this->actingAs(User::factory()->operator()->inactive()->create())
            ->get(route('tools.pdf-compressor'))->assertRedirect(route('login'));
        $this->assertGuest();
    }
}

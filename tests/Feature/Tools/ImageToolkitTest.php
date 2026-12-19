<?php

namespace Tests\Feature\Tools;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImageToolkitTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_operator_can_open_tool_from_operator_tools(): void
    {
        $this->get(route('tools.image-toolkit'))->assertRedirect(route('login'));
        $operator = User::factory()->operator()->create();

        $this->actingAs($operator)->get(route('tools.index'))
            ->assertOk()
            ->assertSee('Image Toolkit')
            ->assertSee(route('tools.image-toolkit'), false);

        $this->actingAs($operator)->get(route('tools.image-toolkit'))
            ->assertOk()
            ->assertSee('data-tool-layout', false)
            ->assertSee('Back to Operator Tools')
            ->assertSee('Compress to a target size')
            ->assertSee('mm + DPI')
            ->assertSee('Process &amp; download all', false)
            ->assertDontSee('New bill (POS)');
    }

    public function test_inactive_operator_is_denied(): void
    {
        $operator = User::factory()->operator()->inactive()->create();

        $this->actingAs($operator)->get(route('tools.image-toolkit'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_images_remain_browser_local_without_livewire_upload_binding(): void
    {
        Storage::fake('local');
        $operator = User::factory()->operator()->create();
        $before = Storage::disk('local')->allFiles();

        $response = $this->actingAs($operator)->get(route('tools.image-toolkit'));

        $response->assertOk()
            ->assertSee('data-image-input', false)
            ->assertSee('type="file"', false)
            ->assertSee('Customer images stay in this tab')
            ->assertSee('Nothing is uploaded, stored, logged or sent to an external service')
            ->assertSee('data-image-editor-canvas', false)
            ->assertSee('data-image-output-preview', false)
            ->assertSee('data-image-process-download', false)
            ->assertDontSee('wire:model="image', false)
            ->assertDontSee('wire:model="file', false);

        $studio = file_get_contents(resource_path('js/image-toolkit/studio.js'));
        $processor = file_get_contents(resource_path('js/image-toolkit/processing.js'));
        $this->assertIsString($studio);
        $this->assertIsString($processor);
        $this->assertStringNotContainsString('fetch(', $studio);
        $this->assertStringNotContainsString('localStorage', $studio);
        $this->assertStringNotContainsString('fetch(', $processor);
        $this->assertStringNotContainsString('localStorage', $processor);
        $this->assertStringContainsString("imageOrientation: 'from-image'", $processor);
        $this->assertStringContainsString('createSourceCanvasStore', $studio);
        $this->assertSame($before, Storage::disk('local')->allFiles());
    }

    public function test_tool_exposes_batch_and_output_safety_controls(): void
    {
        $operator = User::factory()->operator()->create();

        $this->actingAs($operator)->get(route('tools.image-toolkit'))
            ->assertOk()
            ->assertSee('Up to 20 JPG, PNG or WebP files')
            ->assertSee('Exact dimensions are never silently reduced')
            ->assertSee('data-image-target-kb', false)
            ->assertSee('data-image-lock-aspect', false)
            ->assertSee('data-image-output-toolbar', false)
            ->assertSee('PNG')
            ->assertSee('WebP');
    }
}

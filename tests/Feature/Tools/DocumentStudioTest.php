<?php

namespace Tests\Feature\Tools;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentStudioTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_and_active_operator_needs_no_module_permission(): void
    {
        $this->get(route('tools.document-studio'))->assertRedirect(route('login'));
        $operator = User::factory()->operator()->create();

        $this->actingAs($operator)->get(route('tools.index'))
            ->assertOk()
            ->assertSee('Document &amp; ID Card Print', false);
        $this->actingAs($operator)->get(route('tools.document-studio'))
            ->assertOk()
            ->assertSee('data-tool-layout', false)
            ->assertSee('Back to Operator Tools')
            ->assertSee('data-document-mode="id1"', false)
            ->assertSee('data-document-output-toolbar', false)
            ->assertDontSee('New bill (POS)')
            ->assertSee('Select one side to edit')
            ->assertSee('Adjust crop')
            ->assertSee('ID-1')
            ->assertSee('Fit document')
            ->assertSee('Side by side')
            ->assertSee('High-contrast Xerox');
    }

    public function test_inactive_operator_is_denied(): void
    {
        $operator = User::factory()->operator()->inactive()->create();
        $this->actingAs($operator)->get(route('tools.document-studio'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_images_are_browser_local_with_no_upload_or_persistence_binding(): void
    {
        Storage::fake('local');
        $operator = User::factory()->operator()->create();
        $before = Storage::disk('local')->allFiles();

        $response = $this->actingAs($operator)->get(route('tools.document-studio'));

        $response->assertOk()
            ->assertSee('data-document-input', false)
            ->assertSee('data-document-editor', false)
            ->assertSee('x-show="sideItem.loaded"', false)
            ->assertSee('data-document-open-crop', false)
            ->assertSee('data-crop-overlay', false)
            ->assertSee('data-crop-apply', false)
            ->assertSee('data-crop-auto-detect', false)
            ->assertSee('data-crop-help', false)
            ->assertSee('Auto detect only suggests corners')
            ->assertDontSee('Precision tips')
            ->assertDontSee('Crop result')
            ->assertSee('data-document-editor-scroll', false)
            ->assertSee('data-document-notice', false)
            ->assertSee('data-document-quality', false)
            ->assertSee('data-document-preview-page', false)
            ->assertSee('data-arrangement-stacked', false)
            ->assertSee('data-document-error', false)
            ->assertSee('type="file"', false)
            ->assertSee('Customer images never leave this tab')
            ->assertDontSee('wire:model="image', false)
            ->assertDontSee('wire:model="document', false);
        $module = file_get_contents(resource_path('js/document-studio/studio.js'));
        $this->assertIsString($module);
        $this->assertStringNotContainsString('localStorage', $module);
        $this->assertStringNotContainsString('fetch(', $module);
        $this->assertStringContainsString('detectDocumentBoundary', $module);
        $this->assertStringNotContainsString('side.sourceCanvas', $module);
        $this->assertStringContainsString('sourceCanvases.set(side, canvas)', $module);
        $detector = file_get_contents(resource_path('js/document-studio/boundary-detection.js'));
        $this->assertIsString($detector);
        $this->assertStringNotContainsString('fetch(', $detector);
        $this->assertStringNotContainsString('localStorage', $detector);
        $this->assertSame($before, Storage::disk('local')->allFiles());
        $this->assertDatabaseCount('users', 1);
    }

    public function test_print_markup_uses_physical_a4_and_excludes_application_chrome(): void
    {
        $operator = User::factory()->operator()->create();

        $this->actingAs($operator)->get(route('tools.document-studio'))
            ->assertOk()
            ->assertSee('x-text="pageRule"', false)
            ->assertSee('@media print', false)
            ->assertSee('body.document-studio-printing > :not(.document-studio-print)', false)
            ->assertSee('.document-print-page { position: relative', false)
            ->assertSee('object-fit: contain', false)
            ->assertSee('100% / Actual size')
            ->assertSee('contained without stretching')
            ->assertSee('data-document-preview-placement', false);
    }
}

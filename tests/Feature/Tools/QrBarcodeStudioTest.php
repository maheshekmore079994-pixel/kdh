<?php

namespace Tests\Feature\Tools;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QrBarcodeStudioTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_operator_can_open_studio_from_launcher(): void
    {
        $this->get(route('tools.qr-barcode-studio'))->assertRedirect(route('login'));
        $operator = User::factory()->operator()->create();

        $this->actingAs($operator)->get(route('tools.index'))
            ->assertOk()
            ->assertSee('QR &amp; Barcode Studio', false)
            ->assertSee(route('tools.qr-barcode-studio'), false);

        $this->actingAs($operator)->get(route('tools.qr-barcode-studio'))
            ->assertOk()
            ->assertSee('data-tool-layout', false)
            ->assertSee('Back to Operator Tools')
            ->assertSee('QR code')
            ->assertSee('Barcode')
            ->assertSee('Print A4 labels')
            ->assertDontSee('New bill (POS)');
    }

    public function test_inactive_operator_is_denied(): void
    {
        $operator = User::factory()->operator()->inactive()->create();

        $this->actingAs($operator)->get(route('tools.qr-barcode-studio'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_studio_is_browser_local_and_uses_lazy_local_encoders(): void
    {
        $operator = User::factory()->operator()->create();

        $this->actingAs($operator)->get(route('tools.qr-barcode-studio'))
            ->assertOk()
            ->assertSee('Browser-local generation')
            ->assertSee('not uploaded, stored, tracked or sent to any QR service')
            ->assertSee('data-code-download-svg', false)
            ->assertSee('data-code-download-png', false)
            ->assertSee('data-code-print', false)
            ->assertDontSee('wire:model="payload', false);

        $studio = file_get_contents(resource_path('js/qr-barcode/studio.js'));
        $encoder = file_get_contents(resource_path('js/qr-barcode/encoder.js'));
        $this->assertIsString($studio);
        $this->assertIsString($encoder);
        $this->assertStringContainsString("import('./encoder.js')", $studio);
        $this->assertStringContainsString("from 'qrcode'", $encoder);
        $this->assertStringContainsString("from 'jsbarcode'", $encoder);
        $this->assertStringNotContainsString('fetch(', $studio);
        $this->assertStringNotContainsString('XMLHttpRequest', $studio);
        $this->assertStringNotContainsString('localStorage', $studio);
        $this->assertStringNotContainsString('fetch(', $encoder);
    }

    public function test_studio_exposes_required_payloads_formats_and_physical_controls(): void
    {
        $operator = User::factory()->operator()->create();

        $this->actingAs($operator)->get(route('tools.qr-barcode-studio'))
            ->assertOk()
            ->assertSee('WhatsApp')
            ->assertSee('Network name (SSID)')
            ->assertSee('data-code-label-width', false)
            ->assertSee('data-code-label-height', false)
            ->assertSee('data-code-copies', false)
            ->assertSee('data-code-orientation', false)
            ->assertSee('100% / Actual size');

        $logic = file_get_contents(resource_path('js/qr-barcode/logic.js'));
        $this->assertIsString($logic);
        foreach (['Wi-Fi', 'vCard', 'UPI payment', 'Code 128', 'Code 39', 'EAN-13', 'EAN-8'] as $format) {
            $this->assertStringContainsString($format, $logic);
        }
    }
}

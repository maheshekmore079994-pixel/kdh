<?php

namespace Tests\Feature\Admin;

use App\Models\Customer;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Services\InvoiceService;
use App\Services\PaymentService;
use App\Services\SettingsService;
use Database\Seeders\ConfigurationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExportImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_export_then_import_restores_every_table_and_document_file(): void
    {
        Storage::fake('private');
        $this->seed(ConfigurationSeeder::class);
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        app(SettingsService::class)->set('business.name', 'Test Shop Export');

        $customer = Customer::factory()->create(['name' => 'Test Customer Export']);
        $invoice = app(InvoiceService::class)->create(
            ['customer_id' => $customer->id],
            [['type' => 'service', 'description' => 'Test lamination', 'quantity' => 2, 'unit_price' => '30.00']],
        );
        $cash = PaymentMethod::query()->where('code', 'cash')->firstOrFail();
        app(PaymentService::class)->record($invoice, '20.00', $cash->id);
        Storage::disk('private')->put('documents/test-bill.pdf', '%PDF-1.4 test');
        Document::query()->create([
            'documentable_type' => Invoice::class, 'documentable_id' => $invoice->id, 'disk' => 'private',
            'path' => 'documents/test-bill.pdf', 'original_name' => 'bill.pdf', 'mime_type' => 'application/pdf', 'size' => 13,
            'uploaded_by' => $admin->id,
        ]);

        $dir = sys_get_temp_dir().'/kdh-export-test-'.uniqid();
        mkdir($dir);
        $this->artisan('kdh:export', ['--path' => $dir])->assertSuccessful();
        $zip = glob($dir.'/*.zip')[0] ?? null;
        $this->assertNotNull($zip);

        $before = collect(['customers', 'invoices', 'invoice_items', 'payments', 'settings', 'users', 'documents', 'audit_logs'])
            ->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()]);

        // Refuse to overwrite a live database without --force.
        $this->artisan('kdh:import', ['file' => $zip])->assertFailed();

        // Damage the data, then restore.
        Customer::factory()->count(2)->create();
        DB::table('payments')->delete();
        DB::table('settings')->where('key', 'business.name')->update(['value' => 'Wrong name']);
        Storage::disk('private')->delete('documents/test-bill.pdf');
        app(SettingsService::class)->flush();

        $this->artisan('kdh:import', ['file' => $zip, '--force' => true])->assertSuccessful();

        foreach ($before as $table => $count) {
            $this->assertSame($count, DB::table($table)->count(), "{$table} count restored");
        }
        $restored = Invoice::query()->findOrFail($invoice->id);
        $this->assertSame('60.00', $restored->total);
        $this->assertSame('20.00', $restored->paid_amount);
        $this->assertSame('40.00', $restored->balance_due);
        $this->assertSame('Test Shop Export', app(SettingsService::class)->get('business.name'));
        $this->assertTrue(Storage::disk('private')->exists('documents/test-bill.pdf'));
        $this->assertSame(0, Artisan::call('stock:verify'));

        array_map('unlink', glob($dir.'/*'));
        rmdir($dir);
    }
}

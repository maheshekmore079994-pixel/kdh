<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/**
 * Full business-data export for moving a shop from one install to another (desktop SQLite → hosted MySQL,
 * or server → server). Produces one zip: manifest.json, tables/<table>.json and the private document files.
 * Sessions, caches, queue tables and migrations are deliberately left out.
 */
class ExportDataCommand extends Command
{
    protected $signature = 'kdh:export {--path= : Directory or full .zip path to write to (default storage/app/exports)}';

    protected $description = 'Export all business data (tables + attached documents) to a single zip for kdh:import';

    public const FORMAT = 1;

    /** Dependency order: parents before children. Import deletes in reverse and inserts in this order. */
    public const TABLES = [
        'users', 'settings', 'number_sequences', 'units', 'payment_methods',
        'service_categories', 'services', 'service_variants',
        'customers', 'suppliers', 'product_categories', 'products',
        'invoices', 'invoice_items', 'payments',
        'service_jobs', 'job_status_histories',
        'expense_categories', 'expenses',
        'purchases', 'purchase_items', 'supplier_payments',
        'stock_movements', 'documents', 'enquiries', 'print_cost_profiles', 'service_guides',
        'scan_print_orders', 'audit_logs',
    ];

    public function handle(): int
    {
        $target = $this->targetPath();
        @mkdir(dirname($target), 0775, true);

        $zip = new ZipArchive;
        if ($zip->open($target, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            $this->components->error("Cannot create {$target}");

            return self::FAILURE;
        }

        $counts = [];
        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $rows = DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
            $counts[$table] = count($rows);
            $zip->addFromString("tables/{$table}.json", json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        }

        $files = 0;
        $missing = 0;
        if (Schema::hasTable('documents')) {
            foreach (DB::table('documents')->select(['disk', 'path'])->orderBy('id')->cursor() as $doc) {
                $disk = Storage::disk($doc->disk ?: 'private');
                if ($doc->path && $disk->exists($doc->path)) {
                    $zip->addFile($disk->path($doc->path), 'files/'.$doc->path);
                    $files++;
                } else {
                    $missing++;
                }
            }
        }

        $manifest = [
            'format' => self::FORMAT,
            'app' => config('app.name'),
            'exported_at' => now()->toIso8601String(),
            'driver' => DB::connection()->getDriverName(),
            'tables' => $counts,
            'files' => $files,
            'files_missing' => $missing,
        ];
        $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        $zip->close();

        $this->components->info("Exported to {$target}");
        $this->table(['Table', 'Rows'], collect($counts)->map(fn ($n, $t) => [$t, $n])->values()->all());
        $this->line("Document files: {$files}".($missing ? " ({$missing} referenced files were missing on disk)" : ''));
        $this->line('Scan & Print upload files are not exported (they expire within 24 hours).');

        return self::SUCCESS;
    }

    private function targetPath(): string
    {
        $path = (string) $this->option('path');
        $name = 'kdh-export-'.now()->format('Ymd-His').'.zip';

        if ($path === '') {
            return storage_path('app/exports/'.$name);
        }

        return str_ends_with(strtolower($path), '.zip') ? $path : rtrim($path, '/\\').DIRECTORY_SEPARATOR.$name;
    }
}

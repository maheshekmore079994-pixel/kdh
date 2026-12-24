<?php

namespace App\Console\Commands;

use App\Services\SettingsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Throwable;
use ZipArchive;

/**
 * Restores a kdh:export zip into THIS database, replacing all business data (ids are preserved so every
 * invoice/payment/stock link stays intact). Refuses to overwrite a database that already holds transactions
 * unless --force is given. Runs inside one transaction with foreign-key checks off; verifies row counts after.
 */
class ImportDataCommand extends Command
{
    protected $signature = 'kdh:import {file : Path to the kdh-export zip} {--force : Replace existing business data}';

    protected $description = 'Import a kdh:export zip into this database (replaces all business data)';

    private const GUARDED = ['customers', 'invoices', 'payments', 'service_jobs', 'expenses', 'purchases', 'stock_movements'];

    public function handle(): int
    {
        $file = (string) $this->argument('file');
        $zip = new ZipArchive;
        if (! is_file($file) || $zip->open($file) !== true) {
            $this->components->error("Cannot open {$file}");

            return self::FAILURE;
        }

        $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);
        if (! is_array($manifest) || ($manifest['format'] ?? null) !== ExportDataCommand::FORMAT) {
            $this->components->error('Not a KDH export (manifest missing or unsupported format).');

            return self::FAILURE;
        }

        $existing = collect(self::GUARDED)->filter(fn ($t) => Schema::hasTable($t))->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->filter();
        if ($existing->isNotEmpty() && ! $this->option('force')) {
            $this->components->error('This database already contains business data: '.$existing->map(fn ($n, $t) => "{$t}={$n}")->join(', '));
            $this->line('Importing replaces everything. Back up first, then re-run with --force.');

            return self::FAILURE;
        }

        $tables = array_values(array_filter(ExportDataCommand::TABLES, fn ($t) => Schema::hasTable($t) && isset($manifest['tables'][$t])));

        Schema::disableForeignKeyConstraints();
        try {
            DB::transaction(function () use ($zip, $tables): void {
                foreach (array_reverse($tables) as $table) {
                    DB::table($table)->delete();
                }
                foreach ($tables as $table) {
                    $rows = json_decode((string) $zip->getFromName("tables/{$table}.json"), true, 512, JSON_THROW_ON_ERROR);
                    $columns = Schema::getColumnListing($table);
                    foreach (array_chunk($rows, 200) as $chunk) {
                        DB::table($table)->insert(array_map(fn (array $row) => array_intersect_key($row, array_flip($columns)), $chunk));
                    }
                    $this->line(sprintf('  %-22s %6d rows', $table, count($rows)));
                }
            });
        } catch (Throwable $e) {
            Schema::enableForeignKeyConstraints();
            $this->components->error('Import failed, nothing was changed: '.$e->getMessage());

            return self::FAILURE;
        }
        Schema::enableForeignKeyConstraints();

        $restored = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (! str_starts_with($name, 'files/') || str_ends_with($name, '/')) {
                continue;
            }
            Storage::disk('private')->put(substr($name, 6), (string) $zip->getFromIndex($i));
            $restored++;
        }
        $zip->close();

        $mismatch = collect($tables)->filter(fn ($t) => DB::table($t)->count() !== (int) $manifest['tables'][$t]);
        app(SettingsService::class)->flush();
        Artisan::call('cache:clear');

        if ($mismatch->isNotEmpty()) {
            $this->components->error('Row counts differ after import for: '.$mismatch->join(', '));

            return self::FAILURE;
        }

        $this->components->info("Imported {$manifest['exported_at']} export: ".count($tables)." tables, {$restored} document files.");
        $this->line('Next: php artisan stock:verify, then log in and spot-check a recent invoice, the cashbook and Settings.');

        return self::SUCCESS;
    }
}

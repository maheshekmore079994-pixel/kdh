<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('settings')) {
            DB::table('settings')
                ->where('key', 'business.tagline')
                ->where('value', json_encode('CSC & Online Service Center'))
                ->update(['value' => json_encode('Printing & Online Services')]);

            DB::table('settings')
                ->where('key', 'business.logo_path')
                ->whereIn('value', [
                    json_encode('images/brand/kdh-logo.png'),
                    json_encode('images/brand/kdh-logo-600.png'),
                ])
                ->update(['value' => json_encode('images/brand/kdh-mark.png')]);
        }

        if (Schema::hasTable('services')) {
            DB::table('services')
                ->where('name', 'Government service (CSC)')
                ->update(['name' => 'Government online service assistance']);
        }
    }

    public function down(): void
    {
        // The former wording represented a licensed service and must not be restored automatically.
    }
};

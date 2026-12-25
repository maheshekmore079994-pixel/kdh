<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Print devices and print attempts have UUID string primary keys. audit_logs.auditable_id was an unsigned bigint, so
 * MySQL refused the first device enrolment ("Data truncated for column 'auditable_id'") while SQLite accepted it
 * silently. Existing numeric ids are kept as their decimal string.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->string('auditable_id', 64)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('auditable_id')->nullable()->change();
        });
    }
};

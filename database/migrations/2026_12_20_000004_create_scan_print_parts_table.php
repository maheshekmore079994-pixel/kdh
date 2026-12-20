<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scan_print_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('scan_print_draft_id')->nullable()->constrained('scan_print_drafts')->cascadeOnDelete();
            $table->foreignId('scan_print_order_id')->nullable()->constrained('scan_print_orders')->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->uuid('artifact_id')->unique();
            $table->unsignedInteger('byte_length');
            $table->string('orientation', 10);
            $table->string('path')->nullable()->unique();
            $table->string('sha256', 64)->nullable();
            $table->unsignedInteger('pages');
            $table->unsignedInteger('copies');
            $table->string('colour', 10);
            $table->unsignedInteger('unit_paise');
            $table->string('print_status', 20)->default('queued');
            $table->unsignedInteger('print_attempts')->default(0);
            $table->foreignId('printing_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['scan_print_draft_id', 'position']);
            $table->unique(['scan_print_order_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scan_print_parts');
    }
};

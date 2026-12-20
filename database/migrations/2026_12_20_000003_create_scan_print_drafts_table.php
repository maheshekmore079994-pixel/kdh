<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scan_print_drafts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('order_token')->index();
            $table->string('path');
            $table->string('sha256', 64);
            $table->unsignedInteger('pages');
            $table->unsignedInteger('copies');
            $table->string('colour', 10);
            $table->unsignedInteger('unit_paise');
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scan_print_drafts');
    }
};

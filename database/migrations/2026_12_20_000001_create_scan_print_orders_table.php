<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scan_print_orders', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_token')->unique();
            $table->string('path')->nullable();
            $table->string('mime', 32)->nullable();
            $table->unsignedInteger('pages');
            $table->unsignedInteger('first_page');
            $table->unsignedInteger('last_page');
            $table->unsignedInteger('copies');
            $table->string('colour', 10);
            $table->unsignedInteger('unit_paise');
            $table->unsignedInteger('amount_paise');
            $table->string('payment_method', 20);
            $table->string('payment_status', 20)->default('pending');
            $table->string('payment_provider', 32)->default('manual');
            $table->string('payment_reference', 100)->nullable()->unique();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->string('print_status', 20)->default('queued');
            $table->unsignedInteger('print_attempts')->default(0);
            $table->foreignId('printing_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at')->index();
            $table->timestamp('purged_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scan_print_orders');
    }
};

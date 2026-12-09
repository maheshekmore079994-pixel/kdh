<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_guides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 160);
            $table->string('slug', 180)->unique();
            $table->json('aliases')->nullable();
            $table->json('search_keywords')->nullable();
            $table->string('category', 100)->nullable()->index();
            $table->string('state_scope', 60)->default('All India')->index();
            $table->text('summary');
            $table->json('eligibility')->nullable();
            $table->json('documents_required')->nullable();
            $table->json('customer_details_required')->nullable();
            $table->json('process_steps')->nullable();
            $table->json('official_links')->nullable();
            $table->decimal('official_fee', 12, 2)->nullable();
            $table->text('notes')->nullable();
            $table->json('source_urls')->nullable();
            $table->text('search_content')->nullable();
            $table->timestamp('last_verified_at')->nullable();
            $table->string('verification_status', 30)->default('draft')->index();
            $table->boolean('is_active')->default(false)->index();
            $table->timestamps();
            $table->index(['is_active', 'verification_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_guides');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scan_print_orders', function (Blueprint $table) {
            $table->string('dispatch_mode', 12)->default('manual')->index();
        });
        Schema::table('scan_print_parts', function (Blueprint $table) {
            $table->boolean('agent_ready')->default(false);
        });
        Schema::create('print_agent_devices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedTinyInteger('shop_slot')->nullable()->unique();
            $table->string('pairing_hash', 64)->nullable()->unique();
            $table->timestamp('pairing_expires_at')->nullable();
            $table->string('token_hash', 64)->nullable()->unique();
            $table->boolean('automatic_enabled')->default(false);
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('heartbeat_at')->nullable();
            $table->string('local_state', 12)->default('paused');
            $table->json('ready_modes')->nullable();
            $table->string('agent_version', 32)->nullable();
            $table->timestamps();
        });
        Schema::create('print_agent_attempts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('device_id')->constrained('print_agent_devices')->restrictOnDelete();
            $table->foreignId('part_id')->constrained('scan_print_parts')->restrictOnDelete();
            $table->unsignedInteger('attempt_number');
            $table->unique(['part_id', 'attempt_number']);
            $table->string('state', 40);
            $table->json('artifact');
            $table->timestamp('start_before')->nullable();
            $table->string('reason', 64)->nullable();
            $table->json('evidence')->nullable();
            $table->timestamps();
            $table->index(['device_id', 'state']);
            $table->index(['part_id', 'state']);
        });
        Schema::create('print_agent_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('device_id')->constrained('print_agent_devices')->restrictOnDelete();
            $table->string('endpoint', 96);
            $table->uuid('request_key');
            $table->string('body_hash', 64);
            $table->unsignedSmallInteger('status');
            $table->json('result')->nullable();
            $table->timestamps();
            $table->unique(['device_id', 'endpoint', 'request_key'], 'print_agent_request_identity');
        });
        Schema::create('print_agent_events', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('attempt_id')->constrained('print_agent_attempts')->restrictOnDelete();
            $table->string('state', 40);
            $table->string('reason', 64)->nullable();
            $table->json('evidence')->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('print_agent_events');
        Schema::dropIfExists('print_agent_requests');
        Schema::dropIfExists('print_agent_attempts');
        Schema::dropIfExists('print_agent_devices');
        Schema::table('scan_print_parts', function (Blueprint $table) {
            $table->dropColumn('agent_ready');
        });
        Schema::table('scan_print_orders', function (Blueprint $table) {
            $table->dropIndex(['dispatch_mode']);
            $table->dropColumn('dispatch_mode');
        });
    }
};

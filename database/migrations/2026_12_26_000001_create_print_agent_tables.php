<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('print_devices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 60);
            $table->string('token_hash', 64)->unique();
            $table->boolean('automatic_enabled')->default(false);
            $table->string('agent_version', 32)->nullable();
            $table->timestamp('last_heartbeat_at')->nullable();
            $table->string('last_local_state', 16)->nullable();
            $table->json('last_ready_modes')->nullable();
            $table->foreignId('enrolled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('enrolled_at');
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('revoke_reason', 200)->nullable();
            $table->timestamps();
        });

        Schema::create('print_pairing_codes', function (Blueprint $table): void {
            $table->id();
            $table->string('code_hash', 64)->unique();
            $table->string('device_name', 60);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('expires_at')->index();
            $table->timestamp('used_at')->nullable();
            $table->foreignUuid('print_device_id')->nullable()->constrained('print_devices')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('print_attempts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('print_device_id')->constrained('print_devices')->restrictOnDelete();
            $table->foreignId('scan_print_order_id')->constrained('scan_print_orders')->restrictOnDelete();
            $table->foreignId('scan_print_part_id')->constrained('scan_print_parts')->restrictOnDelete();
            $table->uuid('artifact_id')->index();
            $table->string('state', 40)->index();
            $table->string('reason', 40)->nullable();
            $table->timestamp('claimed_at');
            $table->timestamp('authorized_at')->nullable();
            $table->timestamp('start_before')->nullable();
            $table->timestamp('reported_at')->nullable();
            $table->unsignedInteger('spooler_job_id')->nullable();
            $table->unsignedInteger('spooler_status')->nullable();
            $table->integer('engine_exit_code')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->string('resolution_note', 200)->nullable();
            $table->timestamps();
            $table->index(['print_device_id', 'state']);
        });

        Schema::create('print_attempt_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('print_attempt_id')->constrained('print_attempts')->cascadeOnDelete();
            $table->string('state', 40);
            $table->string('reason', 40)->nullable();
            $table->json('evidence')->nullable();
            $table->string('source', 16); // device | server | operator
            $table->timestamp('created_at');
        });

        Schema::create('print_idempotency_keys', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('print_device_id')->constrained('print_devices')->cascadeOnDelete();
            $table->string('endpoint', 80);
            $table->uuid('key');
            $table->string('body_hash', 64);
            $table->unsignedSmallInteger('status');
            $table->text('response')->nullable();
            $table->timestamp('created_at');
            $table->unique(['print_device_id', 'endpoint', 'key']);
        });

        Schema::table('scan_print_parts', function (Blueprint $table): void {
            // Active (non-terminal) automatic attempt. Plain column: the attempt row references the part already.
            $table->uuid('print_attempt_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('scan_print_parts', fn (Blueprint $table) => $table->dropColumn('print_attempt_id'));
        Schema::dropIfExists('print_idempotency_keys');
        Schema::dropIfExists('print_attempt_events');
        Schema::dropIfExists('print_attempts');
        Schema::dropIfExists('print_pairing_codes');
        Schema::dropIfExists('print_devices');
    }
};

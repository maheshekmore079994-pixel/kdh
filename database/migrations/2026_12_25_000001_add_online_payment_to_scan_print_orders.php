<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scan_print_orders', function (Blueprint $table): void {
            $table->string('gateway_order_id', 64)->nullable()->unique()->after('payment_reference');
            $table->timestamp('gateway_checked_at')->nullable()->after('gateway_order_id');
            $table->string('refund_reference', 64)->nullable()->after('gateway_checked_at');
            $table->timestamp('refunded_at')->nullable()->after('refund_reference');
        });

        // Receipts collected through the gateway are a payment method of their own, so reports separate
        // online money from cash/UPI received at the counter (rule 6).
        if (! DB::table('payment_methods')->where('code', 'online')->exists()) {
            DB::table('payment_methods')->insert([
                'code' => 'online',
                'name' => 'Online (Razorpay)',
                'type' => 'online',
                'is_active' => true,
                'sort_order' => 4,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('scan_print_orders', function (Blueprint $table): void {
            $table->dropUnique(['gateway_order_id']);
            $table->dropColumn(['gateway_order_id', 'gateway_checked_at', 'refund_reference', 'refunded_at']);
        });
    }
};

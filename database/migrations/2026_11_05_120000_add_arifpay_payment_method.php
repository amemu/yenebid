<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('payment_methods')->where('code', 'arifpay')->exists()) {
            return;
        }

        DB::table('payment_methods')->insert([
            'code' => 'arifpay',
            'name' => 'ArifPay',
            'driver' => 'arifpay',
            'enabled' => false,
            'fee_percent' => 0,
            'fee_flat' => 0,
            'instructions' => 'Direct wallet payments through ArifPay. Participants choose an available wallet in the Fund wallet modal. Save the ArifPay API key before enabling.',
            'config' => json_encode(['mode' => 'direct']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('payment_methods')->where('code', 'arifpay')->delete();
    }
};

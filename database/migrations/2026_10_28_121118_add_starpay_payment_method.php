<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $exists = DB::table('payment_methods')->where('code', 'starpay')->exists();
        if ($exists) {
            return;
        }

        $now = now();

        DB::table('payment_methods')->insert([
            'code' => 'starpay',
            'name' => 'StarPay',
            'driver' => 'starpay',
            'enabled' => false,
            'fee_percent' => 0,
            'fee_flat' => 0,
            'instructions' => 'Direct Telebirr, CBE Birr, and other StarPay wallets. Participants pick a wallet in the Fund wallet modal. Configure STARPAY_SECRET_KEY and STARPAY_WEBHOOK_SECRET before enabling.',
            'config' => json_encode(['mode' => 'direct']),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        DB::table('payment_methods')->where('code', 'starpay')->delete();
    }
};

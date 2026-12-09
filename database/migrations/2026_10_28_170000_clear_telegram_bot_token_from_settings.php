<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('system_settings')) {
            DB::table('system_settings')
                ->where('key', 'telegram_bot_token')
                ->update(['value' => '']);
        }
    }

    public function down(): void
    {
        // The previous token is intentionally not restored.
    }
};

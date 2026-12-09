<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bonus_programs', function (Blueprint $table): void {
            $table->json('deposit_tiers')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bonus_programs', function (Blueprint $table): void {
            $table->dropColumn('deposit_tiers');
        });
    }
};

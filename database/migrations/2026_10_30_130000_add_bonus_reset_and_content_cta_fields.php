<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('bonus_reset_at', 6)->nullable()->after('last_login_at');
        });

        Schema::table('contents', function (Blueprint $table): void {
            $table->string('cta_label_en', 120)->nullable()->after('body_am');
            $table->string('cta_label_am', 120)->nullable()->after('cta_label_en');
        });
    }

    public function down(): void
    {
        Schema::table('contents', function (Blueprint $table): void {
            $table->dropColumn(['cta_label_en', 'cta_label_am']);
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('bonus_reset_at');
        });
    }
};

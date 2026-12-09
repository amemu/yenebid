<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_contact_challenges', function (Blueprint $table): void {
            $table->id();
            $table->char('token_hash', 64)->unique();
            $table->string('telegram_id', 32);
            $table->string('purpose', 40);
            $table->string('status', 20)->default('pending');
            $table->string('phone', 16)->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamps();
            $table->index(['telegram_id', 'status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_contact_challenges');
    }
};

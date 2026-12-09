<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('auction_items', function (Blueprint $table) {
            $table->string('pickup_location')->nullable()->after('collection_terms');
            $table->text('pickup_instructions')->nullable()->after('pickup_location');
        });
    }

    public function down(): void
    {
        Schema::table('auction_items', function (Blueprint $table) {
            $table->dropColumn(['pickup_location', 'pickup_instructions']);
        });
    }
};

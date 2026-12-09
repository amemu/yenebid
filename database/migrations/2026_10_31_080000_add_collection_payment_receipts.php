<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('auction_settlements', function (Blueprint $table): void {
            $table->string('collection_payment_method', 32)->nullable()->after('wallet_transaction_id');
            $table->string('collection_payment_reference', 120)->nullable()->after('collection_payment_method');
            $table->foreignId('collection_paid_by')->nullable()->after('collection_payment_reference')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('auction_settlements', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('collection_paid_by');
            $table->dropColumn(['collection_payment_method', 'collection_payment_reference']);
        });
    }
};

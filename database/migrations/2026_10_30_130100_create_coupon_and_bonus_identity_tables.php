<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bonus_identity_claims', function (Blueprint $table): void {
            $table->id();
            $table->string('claim_type', 20);
            $table->char('identity_hash', 64);
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamp('claimed_at');
            $table->timestamps();
            $table->unique(['claim_type', 'identity_hash']);
            $table->index(['user_id', 'claim_type']);
        });

        DB::table('bonus_transactions')
            ->select(['id', 'user_id', 'phone_hash', 'fingerprint_hash', 'created_at', 'updated_at'])
            ->where(function ($query): void {
                $query->whereNotNull('phone_hash')->orWhereNotNull('fingerprint_hash');
            })
            ->orderBy('id')
            ->chunkById(500, function ($rows): void {
                foreach ($rows as $row) {
                    foreach (['phone' => $row->phone_hash, 'fingerprint' => $row->fingerprint_hash] as $type => $hash) {
                        if (! $hash) {
                            continue;
                        }
                        DB::table('bonus_identity_claims')->insertOrIgnore([
                            'claim_type' => $type,
                            'identity_hash' => $hash,
                            'user_id' => $row->user_id,
                            'claimed_at' => $row->created_at,
                            'created_at' => $row->created_at,
                            'updated_at' => $row->updated_at,
                        ]);
                    }
                }
            });

        Schema::create('auction_coupons', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->decimal('discount_percent', 5, 2);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('active')->default(true);
            $table->boolean('all_auctions')->default(true);
            $table->unsignedInteger('max_uses_per_user')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['active', 'starts_at', 'ends_at']);
        });

        Schema::create('auction_coupon_auction', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('auction_coupon_id')->constrained('auction_coupons')->cascadeOnDelete();
            $table->foreignId('auction_id')->constrained('auction_items')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['auction_coupon_id', 'auction_id'], 'coupon_auction_unique');
            $table->index('auction_id');
        });

        Schema::create('coupon_redemptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('auction_coupon_id')->nullable()->constrained('auction_coupons')->nullOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('auction_id')->constrained('auction_items')->restrictOnDelete();
            $table->foreignId('payment_transaction_id')->nullable()->constrained('payment_transactions')->nullOnDelete();
            $table->foreignId('bid_id')->nullable()->unique()->constrained('bids')->nullOnDelete();
            $table->string('redemption_key', 191)->unique();
            $table->string('code_snapshot', 40);
            $table->decimal('discount_percent', 5, 2);
            $table->decimal('participation_fee', 18, 2);
            $table->decimal('discount_amount', 18, 2);
            $table->decimal('charged_fee', 18, 2);
            $table->string('status', 20)->default('pending');
            $table->timestamp('redeemed_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'auction_coupon_id', 'status']);
            $table->index(['payment_transaction_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coupon_redemptions');
        Schema::dropIfExists('auction_coupon_auction');
        Schema::dropIfExists('auction_coupons');
        Schema::dropIfExists('bonus_identity_claims');
    }
};

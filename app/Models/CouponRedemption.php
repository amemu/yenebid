<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CouponRedemption extends Model
{
    protected $fillable = [
        'auction_coupon_id',
        'user_id',
        'auction_id',
        'payment_transaction_id',
        'bid_id',
        'redemption_key',
        'code_snapshot',
        'discount_percent',
        'participation_fee',
        'discount_amount',
        'charged_fee',
        'status',
        'redeemed_at',
    ];

    protected function casts(): array
    {
        return ['redeemed_at' => 'datetime'];
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(AuctionCoupon::class, 'auction_coupon_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function auction(): BelongsTo
    {
        return $this->belongsTo(Auction::class);
    }

    public function bid(): BelongsTo
    {
        return $this->belongsTo(Bid::class);
    }
}

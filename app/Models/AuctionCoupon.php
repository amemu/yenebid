<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AuctionCoupon extends Model
{
    protected $fillable = [
        'code',
        'discount_percent',
        'starts_at',
        'ends_at',
        'active',
        'show_on_website',
        'all_auctions',
        'max_uses_per_user',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'active' => 'boolean',
            'show_on_website' => 'boolean',
            'all_auctions' => 'boolean',
            'max_uses_per_user' => 'integer',
        ];
    }

    public function auctions(): BelongsToMany
    {
        return $this->belongsToMany(Auction::class, 'auction_coupon_auction')
            ->withTimestamps();
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(CouponRedemption::class);
    }

    public function isAvailableFor(Auction $auction): bool
    {
        $now = now('UTC');
        if (! $this->active
            || ($this->starts_at && $this->starts_at->greaterThan($now))
            || ($this->ends_at && $this->ends_at->lessThan($now))) {
            return false;
        }

        return $this->all_auctions || $this->auctions()->whereKey($auction->id)->exists();
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AuctionResult extends Model
{
    protected $fillable = [
        'auction_id', 'status', 'winner_user_id', 'winning_bid_id', 'winning_amount',
        'algorithm_version', 'dataset_hash', 'eligible_bid_count', 'calculated_at',
        'approved_by', 'approved_at', 'published_at', 'payment_due_at', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'winning_amount' => 'decimal:2',
            'calculated_at' => 'datetime',
            'approved_at' => 'datetime',
            'published_at' => 'datetime',
            'payment_due_at' => 'datetime',
        ];
    }

    public function auction(): BelongsTo
    {
        return $this->belongsTo(Auction::class);
    }

    public function winner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'winner_user_id');
    }

    public function winningBid(): BelongsTo
    {
        return $this->belongsTo(Bid::class, 'winning_bid_id');
    }

    public function settlement(): HasOne
    {
        return $this->hasOne(AuctionSettlement::class, 'auction_result_id');
    }

    public function details(): HasMany
    {
        return $this->hasMany(AuctionResultDetail::class)->orderBy('amount_minor');
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }

    public function hasWinner(): bool
    {
        return $this->winner_user_id !== null;
    }
}

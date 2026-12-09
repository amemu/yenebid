<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuctionResultDetail extends Model
{
    protected $fillable = [
        'auction_result_id', 'amount', 'amount_minor', 'frequency', 'is_unique',
        'bid_id', 'user_id', 'is_winning',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'is_unique' => 'boolean',
            'is_winning' => 'boolean',
        ];
    }

    public function result(): BelongsTo
    {
        return $this->belongsTo(AuctionResult::class, 'auction_result_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function bid(): BelongsTo
    {
        return $this->belongsTo(Bid::class);
    }
}

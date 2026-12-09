<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AuctionSettlement extends Model
{
    protected $fillable = [
        'reference', 'auction_id', 'user_id', 'auction_result_id', 'amount', 'currency', 'status',
        'due_at', 'paid_at', 'wallet_transaction_id', 'collection_payment_method',
        'collection_payment_reference', 'collection_paid_by', 'idempotency_key', 'default_reason',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'due_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function auction(): BelongsTo
    {
        return $this->belongsTo(Auction::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function result(): BelongsTo
    {
        return $this->belongsTo(AuctionResult::class, 'auction_result_id');
    }

    public function collectionRecorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collection_paid_by');
    }

    public function delivery(): HasOne
    {
        return $this->hasOne(Delivery::class, 'settlement_id');
    }
}

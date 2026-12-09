<?php

namespace App\Models;

use App\Exceptions\ImmutableRecordException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WalletTransaction extends Model
{
    protected $fillable = [
        'reference', 'wallet_id', 'user_id', 'type', 'direction', 'amount', 'bonus_amount', 'currency', 'status',
        'balance_after', 'auction_id', 'bid_id', 'payment_transaction_id', 'external_reference',
        'idempotency_key', 'description', 'initiated_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'bonus_amount' => 'decimal:2',
            'balance_after' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new ImmutableRecordException('Posted wallet transactions cannot be changed. Record a compensating ledger entry instead.');
        });

        static::deleting(function (): void {
            throw new ImmutableRecordException('Posted wallet transactions cannot be deleted.');
        });
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function auction(): BelongsTo
    {
        return $this->belongsTo(Auction::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }

    public function initiator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by');
    }
}

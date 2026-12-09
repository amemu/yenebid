<?php

namespace App\Models;

use App\Exceptions\ImmutableRecordException;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Bid extends Model
{
    protected $fillable = [
        'reference', 'auction_id', 'user_id', 'amount', 'amount_minor', 'precision', 'status',
        'idempotency_key', 'submitted_at', 'ip_address', 'rejection_reason', 'invalidated_by',
        'invalidated_at', 'invalidation_reason',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'submitted_at' => 'datetime',
            'invalidated_at' => 'datetime',
        ];
    }

    /**
     * Return bid value in cents, independent of the auction precision when submitted.
     */
    public function canonicalAmountMinor(): string
    {
        return Money::minor(BigDecimal::of((string) $this->amount), 2);
    }

    protected static function booted(): void
    {
        static::updating(function (Bid $bid): void {
            foreach (['amount', 'amount_minor', 'user_id', 'auction_id', 'reference', 'submitted_at', 'precision'] as $field) {
                if ($bid->isDirty($field)) {
                    throw new ImmutableRecordException('Accepted bids cannot be edited. Invalidate the bid under the published rules instead.');
                }
            }
        });

        static::deleting(function (): void {
            throw new ImmutableRecordException('Bid history cannot be deleted.');
        });
    }

    public function auction(): BelongsTo
    {
        return $this->belongsTo(Auction::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function walletTransactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class);
    }
}

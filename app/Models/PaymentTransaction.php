<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentTransaction extends Model
{
    public function scopeDirectEntryFees(Builder $query): Builder
    {
        return $query->where('status', 'succeeded')->whereNotNull('verified_at')
            ->where('payload->purpose', 'auction_entry_fee')
            ->whereNotNull('payload->bid_id')->where('payload->refund_required', false);
    }

    public function scopeWalletDeposits(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNull('payload->purpose')->orWhere('payload->purpose', '!=', 'auction_entry_fee'));
    }

    protected $fillable = [
        'reference', 'user_id', 'payment_method_id', 'amount', 'fee', 'charged_amount', 'currency',
        'status', 'provider_reference', 'idempotency_key', 'checkout_token', 'payload',
        'failure_reason', 'verified_at', 'verified_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'fee' => 'decimal:2',
            'charged_amount' => 'decimal:2',
            'payload' => 'array',
            'verified_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function method(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_method_id');
    }
}

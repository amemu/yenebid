<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Models\Concerns\UsesUtcTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BonusTransaction extends Model
{
    use UsesUtcTimestamps;

    protected $fillable = [
        'user_id', 'bonus_program_id', 'wallet_id', 'wallet_transaction_id',
        'expiry_wallet_transaction_id', 'type', 'amount', 'amount_remaining', 'amount_used', 'amount_expired', 'amount_reversed',
        'source_type', 'source_id', 'status', 'idempotency_key', 'phone_hash',
        'fingerprint_hash', 'metadata', 'credited_at', 'expires_at',
        'reminder_3d_sent_at', 'reminder_1d_sent_at', 'used_at', 'admin_note',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'amount_remaining' => 'decimal:2',
            'amount_used' => 'decimal:2',
            'amount_expired' => 'decimal:2',
            'amount_reversed' => 'decimal:2',
            'metadata' => 'array',
            'credited_at' => UtcDateTime::class,
            'expires_at' => UtcDateTime::class,
            'reminder_3d_sent_at' => UtcDateTime::class,
            'reminder_1d_sent_at' => UtcDateTime::class,
            'used_at' => UtcDateTime::class,
            'created_at' => UtcDateTime::class,
            'updated_at' => UtcDateTime::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(BonusProgram::class, 'bonus_program_id');
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    public function walletTransaction(): BelongsTo
    {
        return $this->belongsTo(WalletTransaction::class);
    }
}

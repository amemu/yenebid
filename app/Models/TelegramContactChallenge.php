<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TelegramContactChallenge extends Model
{
    protected $fillable = [
        'token_hash',
        'telegram_id',
        'purpose',
        'status',
        'phone',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
        ];
    }
}

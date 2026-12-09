<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Models\Concerns\UsesUtcTimestamps;
use Illuminate\Database\Eloquent\Model;

class BonusExpiryRun extends Model
{
    use UsesUtcTimestamps;

    protected $fillable = [
        'started_at', 'finished_at', 'expired_count', 'expired_amount', 'status', 'message',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => UtcDateTime::class,
            'finished_at' => UtcDateTime::class,
            'created_at' => UtcDateTime::class,
            'updated_at' => UtcDateTime::class,
            'expired_amount' => 'decimal:2',
        ];
    }
}

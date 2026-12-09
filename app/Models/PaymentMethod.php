<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaymentMethod extends Model
{
    protected $fillable = [
        'code', 'name', 'driver', 'enabled', 'fee_percent', 'fee_flat', 'instructions', 'config',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'fee_percent' => 'decimal:4',
            'fee_flat' => 'decimal:2',
            'config' => 'array',
        ];
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class);
    }
}

<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Models\Concerns\UsesUtcTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BonusProgram extends Model
{
    use UsesUtcTimestamps;

    protected $fillable = [
        'type', 'enabled', 'amount', 'title_en', 'title_am', 'description_en', 'description_am',
        'terms_en', 'terms_am', 'banner_path', 'campaign_start_at', 'campaign_end_at', 'expiry_days',
        'welcome_after_phone_verification', 'loyalty_required_bids', 'loyalty_repeats',
        'loyalty_max_awards_per_user', 'loyalty_exclude_bonus_funded_bids', 'deposit_minimum',
        'deposit_percentage', 'deposit_tiers', 'deposit_cap', 'deposit_first_only', 'deposit_max_awards_per_user',
        'display_order', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'amount' => 'decimal:2',
            'campaign_start_at' => UtcDateTime::class,
            'campaign_end_at' => UtcDateTime::class,
            'created_at' => UtcDateTime::class,
            'updated_at' => UtcDateTime::class,
            'welcome_after_phone_verification' => 'boolean',
            'loyalty_repeats' => 'boolean',
            'loyalty_exclude_bonus_funded_bids' => 'boolean',
            'deposit_minimum' => 'decimal:2',
            'deposit_percentage' => 'decimal:2',
            'deposit_tiers' => 'array',
            'deposit_cap' => 'decimal:2',
            'deposit_first_only' => 'boolean',
        ];
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(BonusTransaction::class);
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function activeNow(): bool
    {
        return $this->enabled
            && (! $this->campaign_start_at || $this->campaign_start_at->isPast() || $this->campaign_start_at->isNow())
            && (! $this->campaign_end_at || $this->campaign_end_at->isFuture() || $this->campaign_end_at->isNow());
    }

    public function localized(string $field): ?string
    {
        if ($field === 'title') {
            return $this->title_en;
        }

        $locale = app()->getLocale();
        $amharic = $locale === 'am' ? $this->{$field.'_am'} : null;

        return filled($amharic) ? $amharic : ($this->{$field.'_en'} ?? null);
    }
}

<?php

namespace App\Models;

use App\Services\MediaCleanup;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;
use Illuminate\Database\Eloquent\SoftDeletes;

class Auction extends Model
{
    use SoftDeletes;

    protected $table = 'auction_items';

    protected static function booted(): void
    {
        static::deleting(function (Auction $auction): void {
            if ($auction->isForceDeleting()) {
                app(MediaCleanup::class)->purgeAuction($auction);
            }
        });
    }

    protected $fillable = [
        'reference', 'category_id', 'created_by', 'title', 'slug', 'description', 'condition',
        'location', 'estimated_value', 'min_bid', 'max_bid', 'bid_precision', 'participation_fee',
        'bid_fee', 'opens_at', 'closes_at', 'winner_payment_hours', 'grace_hours', 'collection_terms',
        'pickup_location', 'pickup_instructions',
        'terms', 'status', 'auction_type', 'bids_per_user', 'allow_repeated_amounts',
        'allow_bid_withdrawal', 'result_publication', 'no_winner_policy', 'cancellation_policy',
        'default_consequence', 'reauction_on_default', 'alternate_winner_allowed', 'is_featured',
        'published_at', 'cancelled_at', 'cancellation_reason',
        'retention_archived_at',
    ];

    protected function casts(): array
    {
        return [
            'estimated_value' => 'decimal:2',
            'min_bid' => 'decimal:2',
            'max_bid' => 'decimal:2',
            'participation_fee' => 'decimal:2',
            'bid_fee' => 'decimal:2',
            'opens_at' => 'datetime',
            'closes_at' => 'datetime',
            'published_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'allow_repeated_amounts' => 'boolean',
            'allow_bid_withdrawal' => 'boolean',
            'reauction_on_default' => 'boolean',
            'alternate_winner_allowed' => 'boolean',
            'is_featured' => 'boolean',
            'retention_archived_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function images(): HasMany
    {
        return $this->hasMany(AuctionImage::class)->orderBy('sort_order');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(AuctionParticipant::class);
    }

    public function bids(): HasMany
    {
        return $this->hasMany(Bid::class);
    }

    public function submittedBids(): HasMany
    {
        return $this->bids()->where('status', 'accepted');
    }

    public function result(): HasOne
    {
        return $this->hasOne(AuctionResult::class);
    }

    public function settlement(): HasOne
    {
        return $this->hasOne(AuctionSettlement::class);
    }

    public function delivery(): HasOne
    {
        return $this->hasOne(Delivery::class);
    }

    public function primaryImage(): ?AuctionImage
    {
        if ($this->relationLoaded('images')) {
            return $this->images->firstWhere('is_primary', true) ?? $this->images->first();
        }

        return $this->images()->where('is_primary', true)->first() ?? $this->images()->first();
    }

    public function imageUrl(): string
    {
        $image = $this->primaryImage();

        if (! $image) {
            return asset('images/catalog/placeholder.svg');
        }

        if ($image->disk === 'public' && str_starts_with($image->path, 'images/')) {
            return asset($image->path);
        }

        return Storage::disk($image->disk)->url($image->path);
    }

    public function isOpenForBids(): bool
    {
        return $this->status === 'live'
            && now()->greaterThanOrEqualTo($this->opens_at)
            && now()->lessThan($this->closes_at);
    }

    public function publicStatus(): string
    {
        if ($this->status === 'live' && now()->lessThan($this->opens_at)) {
            return 'scheduled';
        }

        if ($this->status === 'live' && now()->greaterThanOrEqualTo($this->closes_at)) {
            return 'closing';
        }

        return $this->status;
    }

    public function lockedFinancialFields(): bool
    {
        return $this->participants()->exists() || $this->bids()->exists();
    }

    /**
     * Public rules built from admin fee, bid range, and closing deadline.
     *
     * @return list<string>
     */
    public function generatedRules(): array
    {
        $am = app()->getLocale() === 'am';
        $closes = $this->closes_at
            ? $this->closes_at->timezone(config('app.timezone'))->format('d M Y, H:i')
            : 'the published deadline';

        if ($am) {
            $bidRule = $this->bids_per_user === 'multiple'
                ? 'ከዚያ በታተመው ዝቅተኛና ከፍተኛ መጠን መካከል አንድ ወይም ብዙ የታሸጉ ጨረታዎችን ያቅርቡ። እያንዳንዱ ጨረታ የመግቢያ ክፍያ ይከፍላል። ከዝቅተኛ ልዩ መጠን ጋር የሚዛመደው ጨረታ ያሸንፋል።'
                : 'ከዚያ በታተመው ዝቅተኛና ከፍተኛ መጠን መካከል አንድ የታሸገ ጨረታ ያቅርቡ። ከዝቅተኛ ልዩ መጠን ጋር የሚዛመደው ጨረታ ያሸንፋል።';
        } else {
            $bidRule = $this->bids_per_user === 'multiple'
                ? 'Then submit one or more sealed bids between the published minimum and maximum. Each bid charges the entry fee. The lowest amount submitted exactly once wins.'
                : 'Then submit one sealed bid between the published minimum and maximum. The lowest amount submitted exactly once wins.';
        }

        if ($am) {
            return [
                'እያንዳንዱ የታሸገ ጨረታ የመግቢያ ክፍያ '.money($this->participation_fee).' ከቦርሳዎ ይቀነሳል።',
                $bidRule,
                'የጨረታ መጠኑ ሲያስገቡ ከቦርሳዎ አይቀነስም። ካሸነፉ ብቻ የማሸነፊያ መጠኑን ዕቃውን በሚረከቡበት ጊዜ ለአስተዳዳሪው ይከፍላሉ።',
                'ጨረታው በ'.$closes.' የምስራቅ አፍሪካ ሰዓት ይዘጋል።',
                'ውጤቱ እስኪታተም ድረስ የሌሎች ተሳታፊዎች መጠኖች ተደብቀው ይቆያሉ።',
            ];
        }

        return [
            'Each sealed bid charges an entry fee of '.money($this->participation_fee) .' from your wallet.',
            $bidRule,
            'The sealed bid amount is not deducted when submitted. If you win, you pay the winning amount to an administrator when the item is handed over.',
            'Bids close at '.$closes.' East Africa Time.',
            'Other participants\' amounts stay hidden until the result is published.',
        ];
    }

    public function generatedTermsText(): string
    {
        return implode(' ', $this->generatedRules());
    }
}

<?php

namespace App\Models;

use App\Services\MediaCleanup;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuctionImage extends Model
{
    protected $fillable = ['auction_id', 'path', 'disk', 'is_primary', 'sort_order'];

    protected static function booted(): void
    {
        static::deleting(function (AuctionImage $image): void {
            app(MediaCleanup::class)->deleteStored($image->disk ?: 'public', $image->path);
        });
    }

    protected function casts(): array
    {
        return ['is_primary' => 'boolean'];
    }

    public function auction(): BelongsTo
    {
        return $this->belongsTo(Auction::class);
    }
}

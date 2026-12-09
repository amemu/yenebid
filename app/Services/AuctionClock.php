<?php

namespace App\Services;

use App\Models\Auction;

class AuctionClock
{
    public function sync(): array
    {
        $opened = 0;
        $paused = 0;

        Auction::query()
            ->where('status', 'scheduled')
            ->where('opens_at', '<=', now())
            ->where('closes_at', '>', now())
            ->each(function (Auction $auction) use (&$opened): void {
                $auction->status = 'live';
                $auction->save();
                $opened++;
            });

        Auction::query()
            ->whereIn('status', ['live', 'scheduled'])
            ->where('closes_at', '<=', now())
            ->orderBy('id')
            ->each(function (Auction $auction) use (&$paused): void {
                $auction->status = 'paused';
                $auction->save();
                $paused++;
            });

        return ['opened' => $opened, 'paused' => $paused];
    }
}

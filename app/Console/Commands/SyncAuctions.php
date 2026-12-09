<?php

namespace App\Console\Commands;

use App\Services\AuctionClock;
use Illuminate\Console\Command;

class SyncAuctions extends Command
{
    protected $signature = 'auctions:sync';

    protected $description = 'Open scheduled auctions and pause auctions that have passed their closing time';

    public function handle(AuctionClock $clock): int
    {
        $result = $clock->sync();
        $this->info("Opened {$result['opened']} auction(s). Paused {$result['paused']} auction(s).");

        return self::SUCCESS;
    }
}

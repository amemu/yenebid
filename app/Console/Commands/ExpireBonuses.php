<?php

namespace App\Console\Commands;

use App\Services\BonusService;
use Illuminate\Console\Command;

class ExpireBonuses extends Command
{
    protected $signature = 'bonuses:expire';

    protected $description = 'Expire unused wallet bonuses and send expiry reminders';

    public function handle(BonusService $bonuses): int
    {
        $run = $bonuses->runScheduledMaintenance();
        $this->info("Processed {$run->expired_count} expired bonus record(s), totaling {$run->expired_amount} ETB.");

        return self::SUCCESS;
    }
}

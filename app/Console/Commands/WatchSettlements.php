<?php

namespace App\Console\Commands;

use App\Services\SettlementService;
use Illuminate\Console\Command;

class WatchSettlements extends Command
{
    protected $signature = 'settlements:watch';

    protected $description = 'Remind winners about unpaid settlements and default those past the grace period';

    public function handle(SettlementService $settlements): int
    {
        $result = $settlements->remindAndExpire();
        $this->info("Reminded {$result['reminded']}. Defaulted {$result['defaulted']}.");

        return self::SUCCESS;
    }
}

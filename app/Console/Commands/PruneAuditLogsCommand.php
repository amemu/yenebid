<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use Illuminate\Console\Command;

class PruneAuditLogsCommand extends Command
{
    protected $signature = 'audit:prune {--days=365 : Delete audit logs older than this many days}';

    protected $description = 'Delete audit logs older than the retention period (default 1 year)';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $cutoff = now()->subDays($days);

        $deleted = AuditLog::query()
            ->where('created_at', '<', $cutoff)
            ->delete();

        $this->info("Deleted {$deleted} audit log(s) older than {$days} days (before {$cutoff->toDateString()}).");

        return self::SUCCESS;
    }
}

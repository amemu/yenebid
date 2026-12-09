<?php

namespace App\Console\Commands;

use App\Models\ApplicationErrorLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class PruneApplicationErrorLogs extends Command
{
    protected $signature = 'errors:prune';

    protected $description = 'Delete application error-log records older than ten days';

    public function handle(): int
    {
        $cutoff = now()->subDays(10);
        $deleted = 0;

        try {
            ApplicationErrorLog::query()
                ->where('occurred_at', '<', $cutoff)
                ->orderBy('id')
                ->chunkById(500, function ($logs) use (&$deleted): void {
                    $ids = $logs->modelKeys();
                    $deleted += ApplicationErrorLog::query()->whereIn('id', $ids)->delete();
                });
        } catch (Throwable $exception) {
            Log::channel('retention')->error('Error-log retention failed', [
                'at' => now()->toIso8601String(),
                'deleted' => $deleted,
                'error' => class_basename($exception),
            ]);
            $this->error('Error-log cleanup failed; the failure was logged.');

            return self::FAILURE;
        }

        Log::channel('retention')->info('Error-log retention completed', [
            'at' => now()->toIso8601String(),
            'processed' => $deleted,
            'deleted' => $deleted,
            'cutoff' => $cutoff->toIso8601String(),
            'skipped' => 0,
            'errors' => 0,
        ]);
        $this->info("Deleted {$deleted} error log(s) older than ten days.");

        return self::SUCCESS;
    }
}

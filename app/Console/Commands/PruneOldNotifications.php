<?php

namespace App\Console\Commands;

use App\Models\PlatformNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class PruneOldNotifications extends Command
{
    protected $signature = 'notifications:prune';

    protected $description = 'Delete notification records older than two years';

    public function handle(): int
    {
        $cutoff = now()->subYears(2);
        $deleted = 0;

        try {
            PlatformNotification::query()
                ->where('created_at', '<', $cutoff)
                ->orderBy('id')
                ->chunkById(500, function ($notifications) use (&$deleted): void {
                    $ids = $notifications->modelKeys();
                    $deleted += PlatformNotification::query()->whereIn('id', $ids)->delete();
                });
        } catch (Throwable $exception) {
            Log::channel('retention')->error('Notification retention failed', [
                'at' => now()->toIso8601String(),
                'deleted' => $deleted,
                'error' => class_basename($exception),
            ]);
            $this->error('Notification cleanup failed; the failure was logged.');

            return self::FAILURE;
        }

        Log::channel('retention')->info('Notification retention completed', [
            'at' => now()->toIso8601String(),
            'processed' => $deleted,
            'deleted' => $deleted,
            'cutoff' => $cutoff->toIso8601String(),
            'skipped' => 0,
            'errors' => 0,
        ]);
        $this->info("Deleted {$deleted} notification(s) created before {$cutoff->toDateString()}.");

        return self::SUCCESS;
    }
}

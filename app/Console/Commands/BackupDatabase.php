<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

class BackupDatabase extends Command
{
    protected $signature = 'system:backup-database';

    protected $description = 'Write a SQL dump of the application database';

    public function handle(): int
    {
        if (config('database.default') !== 'mysql') {
            $this->error('Database backup currently supports the mysql connection.');

            return self::FAILURE;
        }

        $connection = config('database.connections.mysql');
        Storage::disk('local')->makeDirectory('backups');
        $relative = 'backups/santim-'.now()->format('Ymd-His').'.sql';
        $path = storage_path('app/private/'.$relative);
        if (! is_dir(dirname($path))) {
            $path = storage_path('app/'.$relative);
        }
        $directory = dirname($path);
        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        $command = [
            config('santim.backup.mysqldump'),
            '-h', $connection['host'],
            '-P', (string) $connection['port'],
            '-u', $connection['username'],
            '--single-transaction',
            '--routines',
            $connection['database'],
        ];

        $result = Process::env(['MYSQL_PWD' => (string) $connection['password']])
            ->run($command);

        if (! $result->successful()) {
            $this->error(trim($result->errorOutput()) ?: 'mysqldump failed.');

            return self::FAILURE;
        }

        file_put_contents($path, $result->output());
        $this->info('Backup written to '.$path);

        return self::SUCCESS;
    }
}

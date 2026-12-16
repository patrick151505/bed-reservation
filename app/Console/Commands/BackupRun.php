<?php

namespace App\Console\Commands;

use App\Services\Backup;
use Illuminate\Console\Command;

class BackupRun extends Command
{
    protected $signature = 'backup:run';

    protected $description = 'Back up the database and uploaded files to storage/app/private/backups';

    public function handle(Backup $backup): int
    {
        try {
            $name = $backup->run(app()->runningInConsole() ? 'schedule' : 'manual');
        } catch (\Throwable $e) {
            $this->error('Backup failed: '.$e->getMessage());

            return self::FAILURE;
        }
        $this->info("Backup saved: {$name}");

        return self::SUCCESS;
    }
}

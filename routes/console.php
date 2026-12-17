<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Delete old login log entries every day (keeps config('security.login_log_days')).
// Needs the scheduler running on the server: * * * * * php artisan schedule:run
\Illuminate\Support\Facades\Schedule::command('model:prune', ['--model' => [\App\Models\LoginLog::class, \App\Models\UserInvitation::class, \App\Models\TrustedDevice::class]])->daily();

// Weekly backup: database + uploaded files (config/backup.php). Default Friday 2:00 AM Philippine time.
\Illuminate\Support\Facades\Schedule::command('backup:run')
    ->weeklyOn(config('backup.day', 5), config('backup.time', '02:00'))
    ->timezone(config('backup.timezone', 'Asia/Manila'))
    ->withoutOverlapping(120);

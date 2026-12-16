<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Delete old login log entries every day (keeps config('security.login_log_days')).
// Needs the scheduler running on the server: * * * * * php artisan schedule:run
\Illuminate\Support\Facades\Schedule::command('model:prune', ['--model' => [\App\Models\LoginLog::class]])->daily();

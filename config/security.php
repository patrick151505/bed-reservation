<?php

/*
| Rate limits and login log settings. Change the numbers here (no code changes needed).
*/

return [
    'login' => [
        'per_account' => 5,       // wrong passwords for one email from one network address…
        'account_decay' => 60,    // …within this many seconds, then that email is locked for the rest of it
        'per_ip' => 20,           // failed logins from one network address (any emails)…
        'ip_decay' => 600,        // …within 10 minutes
    ],

    'limits' => [
        'requests_per_minute' => 300, // pages and actions per signed-in user
        'writes_per_minute' => 60,    // saves, uploads and deletes per signed-in user
        'exports_per_minute' => 10,   // CSV exports per user
        'password_changes' => 5,      // password-change attempts per user per 10 minutes
    ],

    // Login log entries older than this are deleted automatically (php artisan model:prune, run daily).
    'login_log_days' => 365,
];

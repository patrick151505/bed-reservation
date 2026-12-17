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
        'invite_views_per_minute' => 30, // invite link page views per network address
        'invite_submits' => 10,          // invite sign-up attempts per network address per 10 minutes
    ],

    // "Keep me logged in": how many days a device can log in with its 6-digit PIN before the password is needed again.
    'pin_device_days' => 30,
    'pin_attempts_per_minute' => 10, // PIN tries per network address per minute (5 wrong on one device forgets it)

    // Invite links: how long a new link works (days), and when old used/expired invites are cleaned up.
    'invite_days' => 7,
    'invite_keep_days' => 90,

    // Login log entries older than this are deleted automatically (php artisan model:prune, run daily).
    'login_log_days' => 365,
];

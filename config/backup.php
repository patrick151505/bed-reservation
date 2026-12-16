<?php

/*
| Automatic backups: the database plus uploaded files (quotation documents, avatars), in one .zip.
| Backups are kept on the private disk (storage/app/private/backups) and only admins can download them.
| Copy them somewhere else now and then (USB, Google Drive): a backup on the same PC is lost with the PC.
*/

return [
    // When the automatic backup runs. Days: 0 = Sunday … 5 = Friday. Time and day are in this timezone.
    'day' => (int) env('BACKUP_DAY', 5),
    'time' => env('BACKUP_TIME', '02:00'),
    'timezone' => env('BACKUP_TIMEZONE', 'Asia/Manila'),

    // How many backups to keep; older ones are deleted after each new backup.
    'keep' => (int) env('BACKUP_KEEP', 8),

    // Admins see a warning when the newest backup is older than this many days.
    'warn_after_days' => (int) env('BACKUP_WARN_DAYS', 8),

    'disk' => 'local',
    'folder' => 'backups',

    // Uploaded-file folders (on the private disk) included in the backup.
    'include_folders' => ['quotations', 'avatars'],

    // Copy every backup to Google Drive (connect it on the Backups page). The Client ID and secret come
    // from a Google Cloud "OAuth client" (type: Web application); never commit them.
    'google' => [
        'client_id' => env('GOOGLE_DRIVE_CLIENT_ID', ''),
        'client_secret' => env('GOOGLE_DRIVE_CLIENT_SECRET', ''),
        'folder_name' => env('GOOGLE_DRIVE_FOLDER', 'IKF Backups'),
        'keep' => (int) env('GOOGLE_DRIVE_KEEP', 12), // backups kept in Google Drive (older ones are deleted there)
    ],

    // Full path to mysqldump. Empty = look in PATH and the usual XAMPP folders.
    'mysqldump' => env('BACKUP_MYSQLDUMP', ''),
];

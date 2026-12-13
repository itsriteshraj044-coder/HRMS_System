<?php

return [
    'title' => 'System & backups',
    'subtitle' => 'Deployment health and data backups.',
    'health' => 'Health checks',
    'status' => ['ok' => 'OK', 'warn' => 'Check', 'fail' => 'Problem'],
    'checks' => [
        'requirements' => 'PHP version and extensions', 'app_key' => 'Application key', 'debug_off' => 'Debug mode off in production',
        'https' => 'HTTPS site address', 'database' => 'Database connection', 'migrations' => 'Database migrations', 'scheduler' => 'Cron / scheduler',
        'queue' => 'Background queue', 'failed_jobs' => 'Failed background jobs', 'storage' => 'Writable storage', 'backups' => 'Recent database backup',
        'installed' => 'Installer locked',
    ],
    'doctor_hint' => 'The same checks run from the command line with: php artisan hrms:doctor',
    'backups' => 'Backups',
    'backups_help' => 'Daily automatic backups (database + private files) via cron; archives older than :days days are pruned (the newest of each kind is always kept). Archives are stored outside the web root.',
    'backup_now' => 'Back up now',
    'backup_done' => 'Backup created.',
    'backup_deleted' => 'Backup deleted.',
    'no_backups' => 'No backups yet.',
    'types' => ['db' => 'Database', 'files' => 'Files'],
    'restore_hint' => 'Restoring replaces all current data and is only possible from the command line: php artisan hrms:backup-restore <file> --force (take a fresh backup first). Also keep copies off the server.',
];

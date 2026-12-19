<?php

use Spatie\Backup\Notifications\Notifiable;
use Spatie\Backup\Notifications\Notifications\BackupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\BackupWasSuccessfulNotification;
use Spatie\Backup\Notifications\Notifications\CleanupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\CleanupWasSuccessfulNotification;
use Spatie\Backup\Notifications\Notifications\HealthyBackupWasFoundNotification;
use Spatie\Backup\Notifications\Notifications\UnhealthyBackupWasFoundNotification;
use Spatie\Backup\Tasks\Cleanup\Strategies\DefaultStrategy;
use Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumAgeInDays;
use Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumStorageInMegabytes;

/*
 * Database backups (spatie/laravel-backup).
 *
 * The database is dumped with pg_dump through its own connection (pgsql_backup, the
 * Supabase session connection on port 5432), zipped, and stored in the private Supabase
 * bucket behind the "backups" disk. Uploaded files are not included: they already live in
 * Supabase storage. Backups run every day at 2:00 AM and old ones are cleaned up daily
 * (routes/console.php). A failed backup is shown on Technical Admin > Backups and in the
 * Technical Admin's Notifications (DatabaseBackups); the package sends no emails.
 */

return [

    'backup' => [
        /*
         * The folder in the bucket that holds the backups.
         */
        'name' => env('BACKUP_NAME', 'evp-database'),

        'source' => [
            'files' => [
                'include' => [],
                'exclude' => [],
                'follow_links' => false,
                'ignore_unreadable_directories' => false,
                'relative_path' => null,
            ],

            /*
             * The connection dumped by pg_dump (config/database.php).
             */
            'databases' => [
                'pgsql_backup',
            ],
        ],

        'database_dump_compressor' => null,
        'database_dump_file_timestamp_format' => null,
        'database_dump_filename_base' => 'database',
        'database_dump_file_extension' => '',

        'destination' => [
            // ZipArchive::CM_DEFAULT; -1 keeps the app running where the zip extension is missing.
            'compression_method' => class_exists(ZipArchive::class) ? ZipArchive::CM_DEFAULT : -1,
            'compression_level' => 9,
            'filename_prefix' => '',
            'disks' => [
                'backups',
            ],
            'continue_on_failure' => false,
        ],

        'temporary_directory' => storage_path('app/backup-temp'),

        /*
         * Optional: set BACKUP_ARCHIVE_PASSWORD to encrypt the zip files.
         */
        'password' => env('BACKUP_ARCHIVE_PASSWORD'),
        'encryption' => 'default',
        'verify_backup' => false,
        'tries' => 1,
        'retry_delay' => 0,
    ],

    /*
     * No package emails (no channels): failures reach the Technical Admin in the app instead.
     */
    'notifications' => [
        'notifications' => [
            BackupHasFailedNotification::class => [],
            UnhealthyBackupWasFoundNotification::class => [],
            CleanupHasFailedNotification::class => [],
            BackupWasSuccessfulNotification::class => [],
            HealthyBackupWasFoundNotification::class => [],
            CleanupWasSuccessfulNotification::class => [],
        ],
        'notifiable' => Notifiable::class,
        'mail' => [
            'to' => env('MAIL_FROM_ADDRESS', 'hello@example.com'),
            'from' => [
                'address' => env('MAIL_FROM_ADDRESS', 'hello@example.com'),
                'name' => env('MAIL_FROM_NAME', 'E-VenturePro'),
            ],
        ],
        'slack' => ['webhook_url' => '', 'channel' => null, 'username' => null, 'icon' => null],
        'discord' => ['webhook_url' => '', 'username' => '', 'avatar_url' => ''],
        'webhook' => ['url' => ''],
    ],

    'log_channel' => null,

    /*
     * php artisan backup:monitor: a backup older than a day, or over 500 MB in all, is
     * reported as unhealthy.
     */
    'monitor_backups' => [
        [
            'name' => env('BACKUP_NAME', 'evp-database'),
            'disks' => ['backups'],
            'health_checks' => [
                MaximumAgeInDays::class => 1,
                MaximumStorageInMegabytes::class => 500,
            ],
        ],
    ],

    /*
     * Every backup is kept for 7 days, then one a day for 16 days, one a week for
     * 8 weeks, one a month for 4 months and one a year for 2 years. The oldest are
     * deleted first if the backups pass 500 MB (Supabase's free tier has 1 GB of storage).
     */
    'cleanup' => [
        'strategy' => DefaultStrategy::class,
        'default_strategy' => [
            'keep_all_backups_for_days' => 7,
            'keep_daily_backups_for_days' => 16,
            'keep_weekly_backups_for_weeks' => 8,
            'keep_monthly_backups_for_months' => 4,
            'keep_yearly_backups_for_years' => 2,
            'delete_oldest_backups_when_using_more_megabytes_than' => 500,
        ],
        'tries' => 1,
        'retry_delay' => 0,
    ],
];

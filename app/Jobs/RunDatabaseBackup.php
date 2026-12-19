<?php

namespace App\Jobs;

use App\Services\DatabaseBackups;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * "Back up now" on Technical Admin > Backups: runs the same database backup as the nightly
 * schedule, in the queue so the page does not wait for it.
 */
class RunDatabaseBackup implements ShouldQueue
{
    use Queueable;

    /** A database dump and upload can take a few minutes. */
    public int $timeout = 600;

    public int $tries = 1;

    public function handle(): void
    {
        try {
            // The backup's own events record the result (DatabaseBackups::succeeded / failed).
            Artisan::call('backup:run', ['--only-db' => true]);
        } finally {
            Cache::forget(DatabaseBackups::RUNNING_KEY);
        }
    }

    public function failed(?Throwable $exception): void
    {
        app(DatabaseBackups::class)->failed($exception?->getMessage() ?? 'The backup job stopped before it finished.');
    }
}

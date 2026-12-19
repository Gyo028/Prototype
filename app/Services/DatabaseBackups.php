<?php

namespace App\Services;

use App\Enums\Role;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Backup\BackupDestination\Backup;
use Spatie\Backup\BackupDestination\BackupDestination;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Technical Admin > Backups: the database backups in the private "backups" bucket
 * (config/backup.php), running one now, downloading one, and what happened last.
 *
 * Backups run every day at 2:00 AM (routes/console.php) and on "Back up now", which runs
 * the backup during the request and reports the result. A lock keeps two backups from
 * running at once. A failed backup is kept here (shown on the page) and sent to the
 * Technical Admins' Notifications; the next successful backup clears it.
 */
class DatabaseBackups
{
    public const PAGE_SIZE = 15;

    /** Held while a backup runs, so only one runs at a time. */
    public const LOCK_KEY = 'backups.running';

    /** The last failure, until a backup succeeds. */
    public const FAILURE_KEY = 'backups.last_failure';

    /** The longest a "Back up now" backup may take, in seconds. */
    public const MAX_SECONDS = 600;

    public function __construct(private readonly InAppNotifications $notifications) {}

    public static function diskName(): string
    {
        return (string) (config('backup.backup.destination.disks')[0] ?? 'backups');
    }

    public static function backupName(): string
    {
        return (string) config('backup.backup.name');
    }

    /* ---------------- The page ---------------- */

    /**
     * One page of backups (newest first), with the totals, the schedule and the last failure.
     *
     * @return array<string, mixed>
     */
    public function overview(int $page): array
    {
        $error = null;
        $backups = collect();

        try {
            $backups = BackupDestination::create(self::diskName(), self::backupName())->backups()->values();
        } catch (Throwable $e) {
            report($e);
            $error = 'The backup storage could not be reached. Check the Supabase bucket and keys.';
        }

        $timezone = AppointmentScheduler::TIMEZONE;
        $rows = $backups->slice(($page - 1) * self::PAGE_SIZE, self::PAGE_SIZE)
            ->map(fn (Backup $b) => [
                'path' => $b->path(),
                'date' => $b->date()->copy()->timezone($timezone)->toIso8601String(),
                'size' => (int) $b->sizeInBytes(),
            ])
            ->values()
            ->all();

        $newest = $backups->first();

        return [
            'backups' => [
                'rows' => $rows,
                'page' => $page,
                'pageSize' => self::PAGE_SIZE,
                'total' => $backups->count(),
            ],
            'summary' => [
                'lastBackupAt' => $newest?->date()->copy()->timezone($timezone)->toIso8601String(),
                'count' => $backups->count(),
                'usedBytes' => (int) $backups->sum(fn (Backup $b) => $b->sizeInBytes()),
                'schedule' => 'Every day at 2:00 AM',
                'bucket' => (string) config('filesystems.disks.'.self::diskName().'.bucket'),
            ],
            'lastFailure' => Cache::get(self::FAILURE_KEY),
            'storageError' => $error,
        ];
    }

    /**
     * Runs a backup now and returns the result for the toast: ['ok' => bool, 'message' => string].
     * The backup's own events record the outcome (succeeded / failed).
     *
     * @return array{ok: bool, message: string}
     */
    public function runNow(): array
    {
        $lock = Cache::lock(self::LOCK_KEY, self::MAX_SECONDS);

        if (! $lock->get()) {
            return ['ok' => false, 'message' => 'A backup is already running. Try again in a moment.'];
        }

        try {
            // Keep going if the page is closed, and allow time for a larger database.
            ignore_user_abort(true);
            set_time_limit(self::MAX_SECONDS);
            $this->prepareDumpFromWeb();

            $exitCode = Artisan::call('backup:run', ['--only-db' => true]);
        } catch (Throwable $e) {
            report($e);
            $this->failed($e->getMessage());
            $exitCode = 1;
        } finally {
            $lock->release();
        }

        if ($exitCode !== 0) {
            $reason = Cache::get(self::FAILURE_KEY)['message'] ?? 'See storage/logs/laravel.log.';

            return ['ok' => false, 'message' => 'The backup failed: '.$reason];
        }

        $newest = rescue(fn () => BackupDestination::create(self::diskName(), self::backupName())->newestBackup(), null, false);

        return [
            'ok' => true,
            'message' => $newest ? 'Backup completed ('.$this->size((int) $newest->sizeInBytes()).').' : 'Backup completed.',
        ];
    }

    /**
     * Prepares pg_dump for a backup started from the page.
     *
     * On Windows, pg_dump needs SystemRoot to look up the database's host name and to make
     * its random "restrict key". The web server's process often lacks it, and the package
     * starts pg_dump with only the variables that PHP lists in $_SERVER or $_ENV. So the
     * Windows folder is put back in all three places. pg_dump is also given a fresh restrict
     * key (alphanumeric, at most 63 characters), so it never has to make one itself.
     */
    private function prepareDumpFromWeb(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $folder = getenv('SystemRoot') ?: getenv('windir')
                ?: ($_SERVER['SystemRoot'] ?? $_SERVER['SYSTEMROOT'] ?? 'C:\\Windows');

            foreach (['SystemRoot', 'windir'] as $name) {
                $value = getenv($name) ?: $folder;
                putenv($name.'='.$value);
                $_SERVER[$name] = $value;
                $_ENV[$name] = $value;
            }
        }

        $key = 'database.connections.pgsql_backup.dump.add_extra_option';
        $options = (string) preg_replace('/\s*--restrict-key=\S+/', '', (string) config($key));
        config([$key => trim($options.' --restrict-key='.Str::random(32))]);
    }

    /** Streams one backup's zip file, when it belongs to this app's backups. */
    public function download(string $path): ?StreamedResponse
    {
        $prefix = self::backupName().'/';

        if (! str_starts_with($path, $prefix) || ! str_ends_with($path, '.zip') || str_contains($path, '..')) {
            return null;
        }

        $disk = Storage::disk(self::diskName());

        if (! $disk->exists($path)) {
            return null;
        }

        return $disk->download($path, self::backupName().'-'.basename($path));
    }

    /* ---------------- Backup events ---------------- */

    public function succeeded(): void
    {
        Cache::forget(self::FAILURE_KEY);
    }

    /**
     * Keeps the failure for the page and tells the Technical Admins, once: the same failure
     * again within 15 minutes (e.g. a second try) does not repeat the notice.
     */
    public function failed(string $message): void
    {
        $reason = self::reasonOf($message);
        $previous = Cache::get(self::FAILURE_KEY);
        $repeat = is_array($previous)
            && ($previous['message'] ?? null) === mb_substr($reason, 0, 300)
            && Carbon::parse($previous['at'])->gt(Carbon::now()->subMinutes(15));

        Cache::forever(self::FAILURE_KEY, [
            'at' => Carbon::now(AppointmentScheduler::TIMEZONE)->toIso8601String(),
            'message' => mb_substr($reason, 0, 300),
        ]);

        if ($repeat) {
            return;
        }

        $this->notifications->notify(
            $this->notifications->usersWithRole(Role::TechnicalAdmin),
            'The database backup failed',
            mb_substr($reason, 0, 160),
            '/technical-admin/backups',
            'system',
        );
    }

    /**
     * The reason a backup failed, without the dump tool's report headings: for a failed
     * pg_dump, the text under "Error Output" (e.g. "pg_dump: error: connection ... failed").
     */
    public static function reasonOf(string $message): string
    {
        if (preg_match('/Error Output\s*=+\s*(.+)$/s', $message, $m) && trim($m[1]) !== '') {
            $message = $m[1];
        }

        return trim((string) preg_replace('/\s+/', ' ', $message), " .\n");
    }

    /** "31.2 KB" */
    private function size(int $bytes): string
    {
        return match (true) {
            $bytes < 1024 => $bytes.' B',
            $bytes < 1024 ** 2 => round($bytes / 1024, 1).' KB',
            $bytes < 1024 ** 3 => round($bytes / 1024 ** 2, 1).' MB',
            default => round($bytes / 1024 ** 3, 2).' GB',
        };
    }
}

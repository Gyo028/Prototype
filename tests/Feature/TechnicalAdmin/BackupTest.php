<?php

use App\Enums\Role;
use App\Models\User;
use App\Services\DatabaseBackups;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Backup\Events\BackupHasFailed;
use Spatie\Backup\Events\BackupWasSuccessful;

/*
 * Technical Admin > Backups: the list of database backups (newest first), backing up now
 * (with the result as a toast), downloading a backup, and what a failed or successful
 * backup leaves behind.
 * The backups disk is faked: no Supabase or pg_dump is needed.
 */

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('backups');
    Cache::flush();

    $this->admin = User::factory()->create(['role' => Role::TechnicalAdmin]);
    $this->folder = DatabaseBackups::backupName();
});

function bkPut(string $folder, string $stamp, int $bytes): string
{
    $path = "{$folder}/{$stamp}.zip";
    Storage::disk('backups')->put($path, str_repeat('x', $bytes));

    return $path;
}

test('the Backups page lists the backups newest first, with the totals', function () {
    bkPut($this->folder, '2026-12-17-02-00-00', 1000);
    bkPut($this->folder, '2026-12-19-02-00-00', 3000);
    bkPut($this->folder, '2026-12-18-02-00-00', 2000);
    Storage::disk('backups')->put('other-app/2026-12-19-02-00-00.zip', 'x');

    $this->actingAs($this->admin)->get(route('technical-admin.backups'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('technical-admin/backups')
            ->where('backups.total', 3)
            ->where('backups.rows.0.path', "{$this->folder}/2026-12-19-02-00-00.zip")
            ->where('backups.rows.0.size', 3000)
            ->where('backups.rows.2.path', "{$this->folder}/2026-12-17-02-00-00.zip")
            ->where('summary.count', 3)
            ->where('summary.usedBytes', 6000)
            ->where('lastFailure', null)
            ->where('storageError', null));
});

test('only the Technical Admin can open the page, back up or download', function () {
    $path = bkPut($this->folder, '2026-12-19-02-00-00', 10);

    foreach ([Role::Owner, Role::ProjectManager, Role::Customer] as $role) {
        $user = User::factory()->create(['role' => $role]);
        $this->actingAs($user)->get(route('technical-admin.backups'))->assertForbidden();
        $this->actingAs($user)->post(route('technical-admin.backups.store'))->assertForbidden();
        $this->actingAs($user)->get(route('technical-admin.backups.download', ['path' => $path]))->assertForbidden();
    }
});

test('Back up now runs the backup and reports the result as a toast', function () {
    Artisan::shouldReceive('call')->once()->with('backup:run', ['--only-db' => true])->andReturnUsing(function () {
        bkPut($this->folder, '2026-12-19-15-03-00', 31970);
        event(new BackupWasSuccessful('backups', $this->folder));

        return 0;
    });

    $this->actingAs($this->admin)->post(route('technical-admin.backups.store'))
        ->assertRedirect()
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Backup completed (31.2 KB).']);
});

test('a failed Back up now reports why, on the toast, the page and in Notifications', function () {
    Artisan::shouldReceive('call')->once()->andReturnUsing(function () {
        event(new BackupHasFailed(new Exception('pg_dump: command not found')));

        return 1;
    });

    $this->actingAs($this->admin)->post(route('technical-admin.backups.store'))
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'error', 'message' => 'The backup failed: pg_dump: command not found']);

    expect($this->admin->notifications()->count())->toBe(1);
});

test('only one backup runs at a time', function () {
    $lock = Cache::lock(DatabaseBackups::LOCK_KEY, 60);
    $lock->get();
    Artisan::shouldReceive('call')->never();

    $this->actingAs($this->admin)->post(route('technical-admin.backups.store'))
        ->assertSessionHas('inertia.flash_data.toast', ['type' => 'error', 'message' => 'A backup is already running. Try again in a moment.']);

    $lock->release();
});

test('a backup downloads; paths outside the backups folder do not', function () {
    $path = bkPut($this->folder, '2026-12-19-02-00-00', 10);
    Storage::disk('backups')->put('other-app/2026-12-19-02-00-00.zip', 'x');
    $this->actingAs($this->admin);

    $this->get(route('technical-admin.backups.download', ['path' => $path]))->assertOk()->assertDownload();
    $this->get(route('technical-admin.backups.download', ['path' => 'other-app/2026-12-19-02-00-00.zip']))->assertNotFound();
    $this->get(route('technical-admin.backups.download', ['path' => "{$this->folder}/../other-app/2026-12-19-02-00-00.zip"]))->assertNotFound();
    $this->get(route('technical-admin.backups.download', ['path' => "{$this->folder}/missing.zip"]))->assertNotFound();
});

test('a failed backup shows on the page and reaches the Technical Admin, until one succeeds', function () {
    event(new BackupHasFailed(new Exception('pg_dump: command not found')));

    expect($this->admin->notifications()->sole()->data)->toMatchArray([
        'title' => 'The database backup failed',
        'body' => 'pg_dump: command not found',
        'url' => '/technical-admin/backups',
        'kind' => 'system',
    ]);
    $this->actingAs($this->admin)->get(route('technical-admin.backups'))
        ->assertInertia(fn (Assert $page) => $page->where('lastFailure.message', 'pg_dump: command not found'));

    event(new BackupWasSuccessful('backups', $this->folder));

    $this->get(route('technical-admin.backups'))->assertInertia(fn (Assert $page) => $page->where('lastFailure', null));
});

test('the nightly backup and cleanup are scheduled', function () {
    $events = collect(app(Illuminate\Console\Scheduling\Schedule::class)->events())->map(fn ($e) => $e->command.' @ '.$e->expression);

    expect($events->first(fn ($c) => str_contains($c, 'backup:run --only-db')))->toContain('0 2 * * *')
        ->and($events->first(fn ($c) => str_contains($c, 'backup:clean')))->toContain('45 1 * * *');
});

test('the failure shows only the reason under the dump tool report', function () {
    $report = "The dump process failed with a non-successful exit code.\nExitcode\n========\n1: General error\n\nOutput\n======\n<no output>\n\nError Output\n============\npg_dump: error: connection to server failed: could not translate host name\n";

    expect(DatabaseBackups::reasonOf($report))->toBe('pg_dump: error: connection to server failed: could not translate host name')
        ->and(DatabaseBackups::reasonOf('Could not connect to the disk.'))->toBe('Could not connect to the disk');
});

test('the same failure twice within 15 minutes is notified once', function () {
    event(new BackupHasFailed(new Exception('pg_dump: error: timeout')));
    event(new BackupHasFailed(new Exception('pg_dump: error: timeout')));

    expect($this->admin->notifications()->count())->toBe(1);

    $this->travel(16)->minutes();
    event(new BackupHasFailed(new Exception('pg_dump: error: timeout')));

    expect($this->admin->notifications()->count())->toBe(2);
});

test('Back up now gives pg_dump its own restrict key, a new one each time', function () {
    $keys = [];
    Artisan::shouldReceive('call')->twice()->andReturnUsing(function () use (&$keys) {
        $options = config('database.connections.pgsql_backup.dump.add_extra_option');
        expect($options)->toStartWith('--schema=public --no-owner --no-privileges')
            ->toMatch('/--restrict-key=[A-Za-z0-9]{32}$/');
        preg_match('/--restrict-key=(\w+)/', $options, $m);
        $keys[] = $m[1];

        return 0;
    });

    $this->actingAs($this->admin)->post(route('technical-admin.backups.store'));
    $this->actingAs($this->admin)->post(route('technical-admin.backups.store'));

    expect($keys)->toHaveCount(2)->and($keys[0])->not->toBe($keys[1]);
});

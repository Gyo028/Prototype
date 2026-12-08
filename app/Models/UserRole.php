<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

/**
 * A row of the `roles` table. Named UserRole so it doesn't clash with the
 * App\Enums\Role enum, which the code uses for role checks and redirects.
 *
 * The table has one row per role and rarely changes, so its names are kept in the
 * cache (nameFor(), idFor()) instead of being queried on every request. Saving or
 * deleting a role clears that copy.
 *
 * @property int $id
 * @property string $name
 * @property string $label
 * @property string|null $description
 */
class UserRole extends Model
{
    protected $table = 'roles';

    protected $fillable = ['name', 'label', 'description'];

    private const CACHE_KEY = 'roles.names-by-id';

    protected static function booted(): void
    {
        static::saved(fn () => self::forget());
        static::deleted(fn () => self::forget());
    }

    /** "customer" for the id of the customer role; null when there is no such id. */
    public static function nameFor(?int $id): ?string
    {
        if ($id === null) {
            return null;
        }

        return self::names()[$id] ?? self::names(fresh: true)[$id] ?? null;
    }

    /** The id of the role with this name ("customer"); null when there is none. */
    public static function idFor(string $name): ?int
    {
        $id = array_search($name, self::names(), true) ?: array_search($name, self::names(fresh: true), true);

        return $id === false ? null : (int) $id;
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Every role's name by id, from the cache. fresh: read the table again (a role added
     * since, e.g. by a seeder run while the old copy was kept).
     *
     * @return array<int, string>
     */
    private static function names(bool $fresh = false): array
    {
        if ($fresh) {
            self::forget();
        }

        return Cache::rememberForever(self::CACHE_KEY, fn () => self::query()->pluck('name', 'id')->all());
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'role_id');
    }
}
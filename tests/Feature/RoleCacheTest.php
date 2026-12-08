<?php

use App\Enums\Role;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Support\Facades\DB;

/*
 * The role names come from the cache (UserRole::nameFor(), idFor()), so reading or
 * setting a user's role asks the roles table at most once.
 */

test('reading a role does not query the roles table again', function () {
    $user = User::factory()->create(['role' => Role::ProjectManager]);
    $fresh = User::query()->findOrFail($user->id);

    DB::enableQueryLog();
    expect($fresh->role)->toBe(Role::ProjectManager)
        ->and($fresh->role)->toBe(Role::ProjectManager)
        ->and(User::query()->findOrFail($user->id)->role)->toBe(Role::ProjectManager);

    $roleQueries = collect(DB::getQueryLog())->filter(fn (array $q) => str_contains($q['query'], '"roles"'));
    expect($roleQueries)->toBeEmpty();
});

test('setting a role and the default customer role still work', function () {
    $user = User::factory()->create(['role' => Role::Owner]);
    expect($user->fresh()->role)->toBe(Role::Owner);

    $user->role = Role::Bookkeeper;
    $user->save();
    expect($user->fresh()->role)->toBe(Role::Bookkeeper)
        ->and($user->fresh()->role_id)->toBe(UserRole::idFor('bookkeeper'));

    $plain = User::query()->create(['name' => 'Plain', 'email' => 'plain@example.com', 'password' => 'password']);
    expect($plain->fresh()->role)->toBe(Role::Customer);
});

test('a renamed role is read fresh, since saving a role clears the cached names', function () {
    $user = User::factory()->create(['role' => Role::Owner]);
    expect($user->fresh()->role)->toBe(Role::Owner);

    $owner = UserRole::query()->where('name', 'owner')->firstOrFail();
    $owner->update(['name' => 'not_a_role']);

    expect($user->fresh()->role)->toBeNull();
});

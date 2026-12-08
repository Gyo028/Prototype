<?php

use App\Enums\Role;
use App\Models\User;

/*
 * After login, the "intended" page (the one a guest tried to open) is used only when the
 * account logging in may open it. A page left over from the last account goes to the new
 * account's home (/dashboard, then its role's page) instead of a 403.
 */

function lrUser(Role $role): User
{
    return User::factory()->create(['role' => $role, 'email_verified_at' => now()]);
}

test("a customer page left over from the last account doesn't send a Project Manager to a 403", function () {
    $pm = lrUser(Role::ProjectManager);

    $this->withSession(['url.intended' => route('customer.dashboard')])
        ->post(route('login.store'), ['email' => $pm->email, 'password' => 'password'])
        ->assertRedirect(route('dashboard'));
});

test('the intended page is kept when the account may open it', function () {
    $pm = lrUser(Role::ProjectManager);

    $this->withSession(['url.intended' => route('project-manager.dashboard')])
        ->post(route('login.store'), ['email' => $pm->email, 'password' => 'password'])
        ->assertRedirect(route('project-manager.dashboard'));
});

test('an intended page on another site or a guest-only page is ignored', function () {
    $pm = lrUser(Role::ProjectManager);

    $this->withSession(['url.intended' => 'https://example.org/phish'])
        ->post(route('login.store'), ['email' => $pm->email, 'password' => 'password'])
        ->assertRedirect(route('dashboard'));

    $this->post(route('logout'));

    $this->withSession(['url.intended' => route('login')])
        ->post(route('login.store'), ['email' => $pm->email, 'password' => 'password'])
        ->assertRedirect(route('dashboard'));
});

test('logging out goes to the home page', function () {
    $this->actingAs(lrUser(Role::Customer))->post(route('logout'))->assertRedirect('/');
    $this->assertGuest();
});

test('Google sign-in also drops a page the customer may not open', function () {
    config(['services.google.client_id' => 'test-client', 'services.google.client_secret' => 'test-secret']);
    $customer = lrUser(Role::Customer);
    App\Models\Customer::create(['user_id' => $customer->id, 'first_name' => 'Andrea', 'last_name' => 'Santos', 'contact_number' => uniqueMobile()]);

    $google = (new Laravel\Socialite\Two\User)
        ->setRaw(['email' => $customer->email, 'email_verified' => true, 'given_name' => 'Andrea', 'family_name' => 'Santos'])
        ->map(['id' => 'google-1', 'email' => $customer->email]);
    Laravel\Socialite\Facades\Socialite::shouldReceive('driver->user')->andReturn($google);

    $this->withSession(['url.intended' => route('project-manager.dashboard')])
        ->get('/auth/google/callback?code=abc')
        ->assertRedirect(route('customer.dashboard'));
});

test('a login looks up the account once, although Fortify checks the password twice', function () {
    $pm = lrUser(Role::ProjectManager);

    Illuminate\Support\Facades\DB::enableQueryLog();
    $this->post(route('login.store'), ['email' => $pm->email, 'password' => 'password'])->assertRedirect();

    $lookups = collect(Illuminate\Support\Facades\DB::getQueryLog())
        ->filter(fn (array $q) => str_contains($q['query'], 'from "users" where "email"'));
    expect($lookups)->toHaveCount(1);
    $this->assertAuthenticatedAs($pm);
});

test('a wrong password is still refused', function () {
    $pm = lrUser(Role::ProjectManager);

    $this->post(route('login.store'), ['email' => $pm->email, 'password' => 'wrong-password'])->assertSessionHasErrors('email');
    $this->assertGuest();
});

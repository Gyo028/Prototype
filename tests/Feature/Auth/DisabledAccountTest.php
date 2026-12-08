<?php

use App\Enums\Role;
use App\Http\Controllers\Auth\GoogleController;
use App\Models\Customer;
use App\Models\User;

/*
 * A disabled account is logged out on its next request, whatever the session driver.
 */

test('an account disabled while logged in is logged out on its next request', function () {
    $user = User::factory()->create(['role' => Role::Customer, 'email_verified_at' => now()]);
    Customer::create(['user_id' => $user->id, 'first_name' => 'Andrea', 'last_name' => 'Santos', 'contact_number' => uniqueMobile()]);

    $this->actingAs($user)->get(route('customer.dashboard'))->assertOk();

    $user->forceFill(['account_status' => User::STATUS_DISABLED])->save();

    $this->actingAs($user->fresh())->get(route('customer.dashboard'))
        ->assertRedirect(route('login'))
        ->assertSessionHas(GoogleController::ERROR_KEY, 'This account is disabled. Please contact us.');
    $this->assertGuest();
});

test('an active account is not affected', function () {
    $pm = User::factory()->create(['role' => Role::ProjectManager, 'email_verified_at' => now()]);

    $this->actingAs($pm)->get(route('project-manager.dashboard'))->assertOk();
    $this->assertAuthenticatedAs($pm);
});

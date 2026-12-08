<?php

use App\Enums\Role;
use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\User;
use Database\Seeders\ServiceAssetSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * My Profile for every staff role (/{role}/profile) and the Notifications placeholder.
 * Staff with an employee record keep their name and contact number there (printed on work
 * orders and contracts); Owner and Technical Admin accounts keep only their name.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(ServiceAssetSeeder::class);

    $this->pm = User::factory()->create(['role' => Role::ProjectManager, 'name' => 'Paolo Reyes', 'email' => 'paolo@example.com']);
    $this->employee = Employee::create([
        'user_id' => $this->pm->id,
        'position_id' => EmployeePosition::where('position_name', 'Project Manager')->value('position_id'),
        'first_name' => 'Paolo',
        'last_name' => 'Reyes',
        'contact_number' => '09181112222',
        'email' => 'paolo@example.com',
    ]);
});

it('shows the Project Manager their profile', function () {
    $this->actingAs($this->pm)->get('/project-manager/profile')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('shared/profile')
            ->where('auth.role', 'project_manager')
            ->where('profile.firstName', 'Paolo')
            ->where('profile.contactNumber', '09181112222')
            ->where('profile.position', 'Project Manager')
            ->where('profile.hasEmployeeRecord', true)
            ->where('updateUrl', '/project-manager/profile'));
});

it('saves the name and contact number on the employee record and the account', function () {
    $this->actingAs($this->pm)->from('/project-manager/profile')
        ->patch('/project-manager/profile', ['first_name' => ' Paulo ', 'last_name' => 'Reyes', 'contact_number' => '+639181234567'])
        ->assertSessionHasNoErrors()
        ->assertRedirect('/project-manager/profile');

    $employee = $this->employee->fresh();
    expect($employee->first_name)->toBe('Paulo')
        ->and($employee->contact_number)->toBe('09181234567')
        ->and($this->pm->fresh()->name)->toBe('Paulo Reyes')
        ->and($this->pm->fresh()->email)->toBe('paolo@example.com');
});

it('needs a valid contact number for staff with an employee record', function () {
    $this->actingAs($this->pm)->patch('/project-manager/profile', ['first_name' => 'Paolo', 'last_name' => 'Reyes', 'contact_number' => '12345'])
        ->assertSessionHasErrors(['contact_number' => 'Enter a valid mobile number (09XXXXXXXXX or +639XXXXXXXXX).']);
    $this->actingAs($this->pm)->patch('/project-manager/profile', ['first_name' => '', 'last_name' => 'Reyes', 'contact_number' => '09181112222'])
        ->assertSessionHasErrors('first_name');
});

it('keeps only the name for an Owner without an employee record', function () {
    $owner = User::factory()->create(['role' => Role::Owner, 'name' => 'Grace Ann']);

    $this->actingAs($owner)->get('/owner/profile')
        ->assertInertia(fn (Assert $page) => $page
            ->where('profile.firstName', 'Grace')
            ->where('profile.lastName', 'Ann')
            ->where('profile.hasEmployeeRecord', false)
            ->where('profile.position', 'Owner'));

    $this->actingAs($owner)->patch('/owner/profile', ['first_name' => 'Grace', 'last_name' => 'Ann Santos'])
        ->assertSessionHasNoErrors();
    expect($owner->fresh()->name)->toBe('Grace Ann Santos');
});

it('gives every staff role its own profile and notifications pages', function (Role $role, string $section) {
    $user = User::factory()->create(['role' => $role]);

    $this->actingAs($user)->get("/{$section}/profile")->assertOk();
    $this->actingAs($user)->get("/{$section}/notifications")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('shared/notifications'));

    // Another role's page stays closed.
    $this->actingAs($user)->get($section === 'owner' ? '/bookkeeper/profile' : '/owner/profile')->assertForbidden();
})->with([
    [Role::ProjectManager, 'project-manager'],
    [Role::DesignSpecialist, 'design-specialist'],
    [Role::Owner, 'owner'],
    [Role::Bookkeeper, 'bookkeeper'],
    [Role::TechnicalAdmin, 'technical-admin'],
]);

it('gives the customer a notifications page too', function () {
    $customer = User::factory()->create(['role' => Role::Customer]);

    $this->actingAs($customer)->get('/customer/notifications')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('shared/notifications')->where('auth.role', 'customer'));
});

<?php

use App\Enums\Role;
use App\Models\User;
use App\Support\DemoMode;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->admin = User::factory()->create(['role' => Role::TechnicalAdmin]);
});

test('demo mode is off by default and the page shows the switch', function () {
    expect(DemoMode::isOn())->toBeFalse();

    $this->actingAs($this->admin)
        ->get(route('technical-admin.demo-mode'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('technical-admin/demo-mode')->where('on', false));
});

test('the Technical Admin can turn demo mode on and off', function () {
    $this->actingAs($this->admin)->patch(route('technical-admin.demo-mode.update'), ['on' => true])->assertRedirect();
    expect(DemoMode::isOn())->toBeTrue();

    $this->actingAs($this->admin)->patch(route('technical-admin.demo-mode.update'), ['on' => false])->assertRedirect();
    expect(DemoMode::isOn())->toBeFalse();
});

test('only the Technical Admin can change demo mode', function () {
    $pm = User::factory()->create(['role' => Role::ProjectManager]);

    $this->actingAs($pm)->patch(route('technical-admin.demo-mode.update'), ['on' => true])->assertForbidden();
    expect(DemoMode::isOn())->toBeFalse();
});

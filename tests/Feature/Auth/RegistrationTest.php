<?php

use App\Enums\Role;
use App\Models\Customer;
use App\Models\User;
use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::registration());
});

function regInput(array $overrides = []): array
{
    return array_merge([
        'first_name' => 'Test',
        'last_name' => 'User',
        'email' => 'test@example.com',
        'contact_number' => '09171230001',
        'company_name' => '',
        'address' => '',
        'password' => 'password',
        'password_confirmation' => 'password',
        'terms' => '1',
    ], $overrides);
}

test('registration screen can be rendered', function () {
    $response = $this->get(route('register'));

    $response->assertOk();
});

test('new users can register, then verify their email before logging in', function () {
    $response = $this->post(route('register.store'), regInput());

    // Not logged in: back to the login page with the "Check your email" modal.
    $this->assertGuest();
    $response->assertRedirect(route('login', absolute: false));
    expect(User::where('email', 'test@example.com')->exists())->toBeTrue();
});

test('registering makes a customer account and its full profile', function () {
    $this->post(route('register.store'), regInput([
        'first_name' => '  Andrea ',
        'last_name' => 'Santos',
        'email' => 'andrea@example.com',
        'contact_number' => '+63 917-123-0002',
        'company_name' => 'Acme Corp.',
    ]));

    $user = User::where('email', 'andrea@example.com')->firstOrFail();
    $customer = Customer::where('user_id', $user->id)->firstOrFail();

    expect($user->role)->toBe(Role::Customer)
        ->and($user->name)->toBe('Andrea Santos')
        ->and($customer->first_name)->toBe('Andrea')
        ->and($customer->contact_number)->toBe('09171230002') // saved as 09…
        ->and($customer->company_name)->toBe('Acme Corp.')
        ->and($customer->address)->toBeNull()
        ->and($customer->isComplete())->toBeTrue();
});

test('an empty required field says "Please fill out this field."', function () {
    $this->from(route('register'))
        ->post(route('register.store'), regInput(['first_name' => '', 'last_name' => ' ', 'email' => '', 'contact_number' => '', 'password' => '', 'password_confirmation' => '']))
        ->assertRedirect(route('register'))
        ->assertSessionHasErrors([
            'first_name' => 'Please fill out this field.',
            'last_name' => 'Please fill out this field.',
            'email' => 'Please fill out this field.',
            'contact_number' => 'Please fill out this field.',
            'password' => 'Please fill out this field.',
        ]);

    expect(User::count())->toBe(0)->and(Customer::count())->toBe(0);
});

test('each field shows one message, the most basic problem first', function () {
    $this->from(route('register'))
        ->post(route('register.store'), regInput(['contact_number' => '12345']))
        ->assertSessionHasErrors(['contact_number' => 'Enter a valid mobile number (09XXXXXXXXX or +639XXXXXXXXX).']);

    expect(session('errors')->get('contact_number'))->toHaveCount(1);
});

test('an email or contact number that is already registered is refused', function () {
    $other = User::factory()->create(['email' => 'taken@example.com']);
    Customer::create(['user_id' => $other->id, 'first_name' => 'Jo', 'last_name' => 'Cruz', 'contact_number' => '09171230001']);

    $this->from(route('register'))
        ->post(route('register.store'), regInput(['email' => 'taken@example.com', 'contact_number' => '+639171230001']))
        ->assertSessionHasErrors([
            'email' => 'This email is already registered.',
            'contact_number' => 'This contact number is already registered.',
        ]);

    expect(Customer::count())->toBe(1);
});

test('creating the account is agreeing to the terms: no checkbox needed', function () {
    $input = regInput(['email' => 'noterms@example.com', 'contact_number' => '09171230099']);
    unset($input['terms']);

    $this->post(route('register.store'), $input)->assertSessionHasNoErrors();

    expect(App\Models\User::query()->where('email', 'noterms@example.com')->exists())->toBeTrue();
});

test('a password needs at least 8 characters, and nothing more', function () {
    $this->post(route('register.store'), regInput(['password' => 'short1', 'password_confirmation' => 'short1']))
        ->assertSessionHasErrors('password');

    $this->post(route('register.store'), regInput(['email' => 'eight@example.com', 'contact_number' => '09171230098', 'password' => 'abcdefgh', 'password_confirmation' => 'abcdefgh']))
        ->assertSessionHasNoErrors();
});

test('a +63 number is kept as 09XXXXXXXXX', function () {
    $this->post(route('register.store'), regInput(['email' => 'plus63@example.com', 'contact_number' => '+63 917 123 0097']))
        ->assertSessionHasNoErrors();

    $user = App\Models\User::query()->where('email', 'plus63@example.com')->firstOrFail();
    expect(App\Models\Customer::query()->where('user_id', $user->id)->value('contact_number'))->toBe('09171230097');
});

test('visitors get address suggestions on the register page when a Google key is set', function () {
    config(['services.google_maps.key' => 'test-key']);
    Illuminate\Support\Facades\Http::fake(['places.googleapis.com/*' => Illuminate\Support\Facades\Http::response(['suggestions' => [
        ['placePrediction' => ['placeId' => 'ChIJ_test_address_1', 'structuredFormat' => ['mainText' => ['text' => '12 Mabini St'], 'secondaryText' => ['text' => 'Marikina, Metro Manila']]]],
    ]])]);

    $this->get(route('register'))->assertInertia(fn (Inertia\Testing\AssertableInertia $page) => $page->where('addressSearch', true));

    $this->getJson('/places?q=12+Mabini&session=abc')
        ->assertOk()
        ->assertJsonPath('suggestions.0.name', '12 Mabini St');
});

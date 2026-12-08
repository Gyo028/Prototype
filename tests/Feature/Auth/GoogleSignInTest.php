<?php

use App\Enums\Role;
use App\Http\Controllers\Auth\GoogleController;
use App\Models\Customer;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

/*
 * "Continue with Google": the account is found by the email Google confirms. Customers
 * sign in, staff are refused, and a new customer's account is made right away; the
 * dashboard asks for the contact number. In the small window, the callback answers with
 * a page that hands the next address to the opener.
 */

beforeEach(function () {
    $this->withoutVite();
    config([
        'services.google.client_id' => 'test-client',
        'services.google.client_secret' => 'test-secret',
        'services.google.redirect' => 'http://localhost/auth/google/callback',
    ]);
});

/** Google answers the callback with this account. */
function gsGoogle(string $email, bool $verified = true, string $given = 'Andrea', string $family = 'Santos'): void
{
    $user = (new SocialiteUser)
        ->setRaw(['email' => $email, 'email_verified' => $verified, 'given_name' => $given, 'family_name' => $family])
        ->map(['id' => 'google-123', 'email' => $email, 'name' => "{$given} {$family}"]);

    Socialite::shouldReceive('driver->user')->andReturn($user);
}

function gsCustomer(string $email, bool $verified = true): User
{
    $user = User::factory()->create(['email' => $email, 'role' => Role::Customer, 'email_verified_at' => $verified ? now() : null]);
    Customer::create([
        'user_id' => $user->id,
        'first_name' => 'Andrea',
        'last_name' => 'Santos',
        'contact_number' => uniqueMobile(),
    ]);

    return $user;
}

test('the button sends the browser to Google', function () {
    Socialite::shouldReceive('driver->redirect')->andReturn(redirect('https://accounts.google.com/o/oauth2/auth'));

    $this->get('/auth/google/redirect')->assertRedirect('https://accounts.google.com/o/oauth2/auth');
});

test('without the small window, the callback redirects as usual', function () {
    gsGoogle('new@example.com');

    $this->withSession([GoogleController::POPUP_KEY => false])->get('/auth/google/callback?code=abc')
        ->assertRedirect(route('customer.dashboard'));
});

test('without a Google client, the login page says so', function () {
    config(['services.google.client_id' => null]);

    $this->get('/auth/google/redirect')
        ->assertRedirect(route('login'))
        ->assertSessionHas(GoogleController::ERROR_KEY);
});

test('an existing customer gets no welcome dialog', function () {
    gsCustomer('andrea@example.com');
    gsGoogle('andrea@example.com');

    $this->get('/auth/google/callback?code=abc')->assertSessionMissing(GoogleController::WELCOME_KEY);
});

test('a customer is signed in by their Google email, whatever its letter case, and marked verified', function () {
    $user = gsCustomer('andrea@example.com', verified: false);
    gsGoogle('Andrea@Example.com');

    $this->get('/auth/google/callback?code=abc&state=xyz')->assertRedirect(route('customer.dashboard'));

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});

test("an account registered by someone else with this email loses that person's password", function () {
    // Registered with the owner's email and the other person's password, never verified.
    $user = gsCustomer('owner@example.com', verified: false);
    $user->forceFill(['password' => 'their-password'])->save();
    gsGoogle('owner@example.com');

    $this->get('/auth/google/callback?code=abc')->assertRedirect(route('customer.dashboard'));
    $this->assertAuthenticatedAs($user);
    expect(Illuminate\Support\Facades\Hash::check('their-password', $user->fresh()->password))->toBeFalse();

    // That password no longer logs in.
    $this->post(route('logout'));
    $this->post(route('login.store'), ['email' => 'owner@example.com', 'password' => 'their-password'])->assertSessionHasErrors();
    $this->assertGuest();
});

test('a verified account keeps its password when signing in with Google', function () {
    $user = gsCustomer('verified@example.com');
    $user->forceFill(['password' => 'my-password'])->save();
    gsGoogle('verified@example.com');

    $this->get('/auth/google/callback?code=abc');

    expect(Illuminate\Support\Facades\Hash::check('my-password', $user->fresh()->password))->toBeTrue();
});

test('a staff account is refused and must use its password', function () {
    User::factory()->create(['email' => 'pm@example.com', 'role' => Role::ProjectManager]);
    gsGoogle('pm@example.com');

    $this->get('/auth/google/callback?code=abc')
        ->assertRedirect(route('login'))
        ->assertSessionHas(GoogleController::ERROR_KEY, 'Staff accounts log in with their email and password.');

    $this->assertGuest();
});

test('a disabled customer account is refused', function () {
    $user = gsCustomer('andrea@example.com');
    $user->forceFill(['account_status' => User::STATUS_DISABLED])->save();
    gsGoogle('andrea@example.com');

    $this->get('/auth/google/callback?code=abc')->assertSessionHas(GoogleController::ERROR_KEY, 'This account is disabled. Please contact us.');
    $this->assertGuest();
});

test('a Google email that is not verified is refused', function () {
    gsGoogle('new@example.com', verified: false);

    $this->get('/auth/google/callback?code=abc')->assertSessionHas(GoogleController::ERROR_KEY);
    $this->assertGuest();
    expect(User::query()->where('email', 'new@example.com')->exists())->toBeFalse();
});

test('cancelling on Google goes back to the login page with a message', function () {
    $this->get('/auth/google/callback?error=access_denied')
        ->assertRedirect(route('login'))
        ->assertSessionHas(GoogleController::ERROR_KEY, 'Google sign-in was cancelled.');
});

test('the login page shows why Google sign-in failed', function () {
    $this->withSession([GoogleController::ERROR_KEY => 'Google sign-in was cancelled.'])
        ->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page->component('auth/login')->where('googleError', 'Google sign-in was cancelled.'));
});

test('a new customer is made right away from Google, verified and signed in, without a contact number yet', function () {
    gsGoogle('new@example.com', given: 'Bea', family: 'Reyes');

    $this->get('/auth/google/callback?code=abc')->assertRedirect(route('customer.dashboard'));

    $user = User::query()->where('email', 'new@example.com')->firstOrFail();
    $customer = Customer::query()->where('user_id', $user->id)->firstOrFail();
    $this->assertAuthenticatedAs($user);
    expect($user->role)->toBe(Role::Customer)
        ->and($user->name)->toBe('Bea Reyes')
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and($customer->first_name)->toBe('Bea')
        ->and($customer->contact_number)->toBeNull()
        ->and($customer->isComplete())->toBeFalse();
});

test('the dashboard opens the welcome dialog on the first visit only, and asks until the contact number is saved', function () {
    gsGoogle('new@example.com', given: 'Bea', family: 'Reyes');
    $this->get('/auth/google/callback?code=abc')->assertSessionHas(GoogleController::WELCOME_KEY, true);

    $this->get(route('customer.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('welcome', true)
        ->where('profileMissing', true)
        ->where('setup.firstName', 'Bea')
        ->where('setup.lastName', 'Reyes')
        ->where('setup.email', 'new@example.com'));

    // Skipped ("I'll do this later"): no dialog by itself any more, still asked for.
    $this->get(route('customer.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('welcome', false)
        ->where('profileMissing', true));

    $this->patch(route('customer.profile.update'), [
        'first_name' => 'Bea',
        'last_name' => 'Reyes',
        'contact_number' => '09175550101',
        'company_name' => '',
        'address' => '',
    ])->assertRedirect(route('customer.dashboard'));

    $this->get(route('customer.dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('profileMissing', false)
        ->where('setup', null));
});

test('without a given name from Google, the first name comes from the email', function () {
    gsGoogle('bea.reyes@example.com', given: '', family: '');
    $this->get('/auth/google/callback?code=abc');

    $user = User::query()->where('email', 'bea.reyes@example.com')->firstOrFail();
    expect(Customer::query()->where('user_id', $user->id)->value('first_name'))->toBe('bea.reyes');
});

test('in the small window, the callback hands the dashboard to the page that opened it', function () {
    Socialite::shouldReceive('driver->redirect')->andReturn(redirect('https://accounts.google.com/o/oauth2/auth'));
    $this->get('/auth/google/redirect?popup=1')->assertRedirect('https://accounts.google.com/o/oauth2/auth');

    $this->assertTrue(session(GoogleController::POPUP_KEY));
    gsGoogle('new@example.com');

    $this->withSession([GoogleController::POPUP_KEY => true])->get('/auth/google/callback?code=abc')
        ->assertOk()
        ->assertViewIs('auth.google-popup')
        ->assertViewHas('target', route('customer.dashboard'))
        ->assertViewHas('error', null)
        ->assertViewHas('welcome', true)
        ->assertSee('Your account is ready');
    $this->assertAuthenticated();
});

test('in the small window, a refusal hands the login page and its message to the opener', function () {
    $staff = User::factory()->create(['email' => 'pm@example.com', 'role' => Role::ProjectManager, 'email_verified_at' => now()]);
    gsGoogle($staff->email);

    $this->withSession([GoogleController::POPUP_KEY => true])->get('/auth/google/callback?code=abc')
        ->assertViewIs('auth.google-popup')
        ->assertViewHas('target', route('login'))
        ->assertSee("Couldn't sign you in", false)
        ->assertSessionHas(GoogleController::ERROR_KEY, 'Staff accounts log in with their email and password.');
    $this->assertGuest();
});

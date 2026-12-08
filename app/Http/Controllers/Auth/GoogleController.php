<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Fortify\CreateNewUser;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Responses\LoginResponse;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

/**
 * "Continue with Google" on the login and register pages (Laravel Socialite).
 *
 * Google confirms the email, and the account is found by that email (no Google id is kept):
 *  - a customer account: signed in. One not verified yet is marked verified, and its password
 *    is replaced (whoever registered it may not own the email);
 *  - a staff account: refused; staff log in with their email and password;
 *  - no account: a customer account is made right away, already verified, with the name and
 *    email from Google (continuing with Google agrees to the terms), and signed in. The
 *    dashboard then asks for the contact number before the first service request.
 *
 * Any problem (cancelled, Google unreachable, an unverified Google email) goes back to the
 * login page with a message.
 *
 * The button opens Google in a small window (?popup=1). The callback then answers with a
 * short page (auth/google-popup) that hands the next address to the page that opened the
 * window and closes it. A blocked popup falls back to a full-page redirect.
 */
class GoogleController extends Controller
{
    /** Flashed for a new account: the dashboard opens its welcome dialog once. */
    public const WELCOME_KEY = 'google.welcome';

    /** Set while the sign-in runs in the small window. */
    public const POPUP_KEY = 'google.popup';

    /** The login page's message after a failed Google sign-in. */
    public const ERROR_KEY = 'googleError';

    public static function configured(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    public function redirect(Request $request): RedirectResponse|SymfonyRedirect|View
    {
        $request->session()->put(self::POPUP_KEY, $request->boolean('popup'));

        if (! self::configured()) {
            return $this->finish($request, $this->fail('Google sign-in is not set up yet. Please log in with your email and password.'));
        }

        return Socialite::driver('google')->redirect();
    }

    public function callback(Request $request): RedirectResponse|View
    {
        return $this->finish($request, $this->outcome($request));
    }

    /**
     * In the small window: a page that sends the opener to the same address and closes.
     * The flashed message and the new session cookie are shared, so the opener sees them.
     */
    private function finish(Request $request, RedirectResponse $to): RedirectResponse|View
    {
        if (! $request->session()->pull(self::POPUP_KEY, false)) {
            return $to;
        }

        $error = $request->session()->get(self::ERROR_KEY);

        return view('auth.google-popup', [
            'target' => $to->getTargetUrl(),
            'error' => $error,
            'welcome' => (bool) $request->session()->get(self::WELCOME_KEY, false),
        ]);
    }

    private function outcome(Request $request): RedirectResponse
    {
        if ($request->filled('error')) {
            return $this->fail('Google sign-in was cancelled.');
        }

        try {
            $google = Socialite::driver('google')->user();
        } catch (Throwable $e) {
            Log::warning('Google sign-in failed: '.$e->getMessage());

            return $this->fail('We could not sign you in with Google. Please try again.');
        }

        $email = Str::lower(trim((string) $google->getEmail()));
        $raw = (array) $google->getRaw();
        $verified = (bool) ($raw['email_verified'] ?? $raw['verified_email'] ?? false);

        if ($email === '' || ! $verified) {
            return $this->fail('Your Google account has no verified email address. Please register with your email instead.');
        }

        $user = User::query()->whereRaw('lower(email) = ?', [$email])->first();

        if ($user !== null) {
            return $this->signIn($request, $user);
        }

        // No account yet: a customer account from what Google gave, already verified.
        // The contact number comes later, on the dashboard (Customer::isComplete()).
        $user = DB::transaction(function () use ($email, $raw) {
            $name = fn (string $key) => Str::limit(trim((string) ($raw[$key] ?? '')), 50, '');

            $input = CreateNewUser::clean([
                'first_name' => $name('given_name') ?: Str::limit(Str::before($email, '@'), 50, ''),
                'last_name' => $name('family_name'),
                'email' => $email,
                'contact_number' => null,
                'company_name' => null,
                'address' => null,
            ]);

            // A random password: the account signs in with Google, or sets a password through "Forgot password?".
            $user = CreateNewUser::createCustomer($input, ['password' => Str::password(40)]);
            $user->markEmailAsVerified();

            return $user;
        });

        $request->session()->flash(self::WELCOME_KEY, true);

        return $this->signIn($request, $user);
    }

    private function signIn(Request $request, User $user): RedirectResponse
    {
        if ($user->role !== Role::Customer) {
            return $this->fail('Staff accounts log in with their email and password.');
        }

        if (! $user->isActive()) {
            return $this->fail('This account is disabled. Please contact us.');
        }

        // Google has confirmed the email. An account that was never verified may have been
        // registered by someone else with this email and a password they know; that password
        // is replaced with a random one, so only the email's owner gets in (they can set a
        // password through "Forgot password?").
        if (! $user->hasVerifiedEmail()) {
            $user->forceFill([
                'password' => Str::password(40),
                'remember_token' => null,
                'email_verified_at' => now(),
            ])->save();
        }

        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return LoginResponse::redirectFor($request, $user, route(Role::Customer->homeRoute()));
    }

    private function fail(string $message): RedirectResponse
    {
        return to_route('login')->with(self::ERROR_KEY, $message);
    }
}

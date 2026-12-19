<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Auth\LoginRateLimiter;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\GoogleController;
use App\Http\Responses\LoginResponse;
use App\Http\Responses\LogoutResponse;
use App\Http\Responses\RegisterResponse;
use App\Services\VenuePlaces;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;
use Laravel\Fortify\Contracts\RegisterResponse as RegisterResponseContract;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\LoginRateLimiter as FortifyLoginRateLimiter;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // After registering: back to the login page with the "Check your email" modal.
        $this->app->singleton(RegisterResponseContract::class, RegisterResponse::class);
        // After login: the intended page only if this account's role may open it (LoginResponse).
        $this->app->singleton(LoginResponseContract::class, LoginResponse::class);
        $this->app->singleton(TwoFactorLoginResponseContract::class, LoginResponse::class);
        // After logout: the browser's saved pages are cleared, so Back can't show the last account's pages.
        $this->app->singleton(LogoutResponseContract::class, LogoutResponse::class);
        // Login throttling reuses the account the login check finds (one lookup per login).
        $this->app->bind(FortifyLoginRateLimiter::class, LoginRateLimiter::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);

        // Login check: correct email + password, and the account must not be disabled.
        // Returning null makes Fortify show "Invalid credentials." (lang/en/auth.php).
        // Correct but not verified yet: not logged in; the login page shows the
        // "Verify your email first" modal (EmailVerificationController).
        //
        // With two-factor login on, Fortify asks this twice per login (once to see whether the
        // account uses two-factor, once to log in). The first answer is kept on the request, so
        // the slow password check runs only once. The account itself comes from
        // LoginRateLimiter::account(), which login throttling shares, so it is looked up once.
        Fortify::authenticateUsing(function (Request $request) {
            if ($request->attributes->has('login.user')) {
                $user = $request->attributes->get('login.user');
            } else {
                $user = LoginRateLimiter::account($request);

                if (! $user || ! $user->isActive() || ! Hash::check((string) $request->input('password'), $user->password)) {
                    $user = null;
                }

                $request->attributes->set('login.user', $user);
            }

            if ($user === null) {
                return null;
            }

            if (! $user->hasVerifiedEmail()) {
                EmailVerificationController::remember($request, $user, 'login');

                throw ValidationException::withMessages(['verification' => 'Verify your email first.']);
            }

            return $user;
        });
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
            // The "Verify your email" modal, after registering or logging in unverified.
            'verification' => EmailVerificationController::modal($request),
            // Why "Continue with Google" didn't sign in (GoogleController).
            'googleError' => $request->session()->get(GoogleController::ERROR_KEY),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/reset-password', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/forgot-password', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/verify-email', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::registerView(fn () => Inertia::render('auth/register', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
            // Address suggestions (Google Places), when a key is set.
            'addressSearch' => VenuePlaces::enabled(),
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/two-factor-challenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/confirm-password'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('passkeys', function (Request $request) {
            return Limit::perMinute(10)->by(
                ($request->input('credential.id') ?: $request->session()->getId()).'|'.$request->ip(),
            );
        });
    }
}
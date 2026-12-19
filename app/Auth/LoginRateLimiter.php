<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Http\Request;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\LoginRateLimiter as FortifyLoginRateLimiter;

/**
 * Fortify's login rate limiter, sharing one account lookup per login request.
 *
 * Fortify keys failed-login throttling by the account (so the same account can't be tried
 * under different spellings of its email), which makes it look the account up by email.
 * The login check in FortifyServiceProvider looks up the same account, so both use
 * account() and the database is asked once per login.
 */
class LoginRateLimiter extends FortifyLoginRateLimiter
{
    private const KEY = 'login.account';

    /**
     * The account the login request's email belongs to, found once per request. Whether it
     * is active or the password is right is checked by the caller.
     */
    public static function account(Request $request): ?User
    {
        $email = $request->input(Fortify::username());

        if (! is_string($email) || $email === '') {
            return null;
        }

        [$cachedEmail, $user] = $request->attributes->get(self::KEY, [null, null]);

        if ($cachedEmail !== $email) {
            $user = User::where(Fortify::username(), $email)->first();
            $request->attributes->set(self::KEY, [$email, $user]);
        }

        return $user;
    }

    /**
     * @param  Request  $request
     * @return \Illuminate\Contracts\Auth\Authenticatable|null
     */
    protected function resolveUser(Request $request)
    {
        return self::account($request);
    }
}

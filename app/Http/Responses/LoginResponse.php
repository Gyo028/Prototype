<?php

namespace App\Http\Responses;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;
use Laravel\Fortify\Fortify;
use Throwable;

/**
 * Where a login lands (email and password, the two-factor step, and Google).
 *
 * Laravel keeps the page a guest tried to open (the "intended" page) and goes there after
 * login. That page can belong to the account that was logged in before, for example a
 * customer page opened with Back after logging out. So the intended page is used only when
 * the account now logging in may open it; otherwise it goes to its own role's home.
 */
class LoginResponse implements LoginResponseContract, TwoFactorLoginResponseContract
{
    public function toResponse($request): JsonResponse|RedirectResponse
    {
        if ($request->wantsJson()) {
            return new JsonResponse(['two_factor' => false]);
        }

        return self::redirectFor($request, $request->user());
    }

    /** The intended page if this account may open it, else the account's home. */
    public static function redirectFor(Request $request, User $user, ?string $home = null): RedirectResponse
    {
        $intended = $request->session()->pull('url.intended');

        // Otherwise /dashboard, which sends each role to its own home.
        return redirect()->to(is_string($intended) && self::canOpen($user, $intended) ? $intended : ($home ?? Fortify::redirects('login')));
    }

    /** True when the URL is a page of this site that the account's role may open. */
    public static function canOpen(User $user, string $url): bool
    {
        if (parse_url($url, PHP_URL_HOST) !== null && parse_url($url, PHP_URL_HOST) !== request()->getHost()) {
            return false;
        }

        try {
            /** @var Route $route */
            $route = Router::getRoutes()->match(Request::create($url, 'GET'));
        } catch (Throwable) {
            return false;
        }

        // Guest-only pages (login, register, Google) make no sense right after logging in.
        // Fortify's routes use "guest:web", ours plain "guest".
        $middleware = $route->gatherMiddleware();
        foreach ($middleware as $name) {
            if (is_string($name) && ($name === 'guest' || str_starts_with($name, 'guest:'))) {
                return false;
            }
        }

        foreach ($middleware as $name) {
            if (is_string($name) && str_starts_with($name, 'role:')) {
                $roles = array_map(fn (string $role) => Role::tryFrom($role), explode(',', substr($name, 5)));

                return in_array($user->role, $roles, true);
            }
        }

        return true;
    }
}

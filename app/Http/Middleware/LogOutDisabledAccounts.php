<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Auth\GoogleController;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * A disabled account is logged out on its next request, wherever it is logged in.
 *
 * Archiving an account (Technical Admin > Users) also deletes its rows in the sessions
 * table, but that only works with the database session driver. This check works with any
 * driver (file, cookie, Redis), and costs no query: the user is loaded on every request.
 */
class LogOutDisabledAccounts
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && ! $user->isActive()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            // The login page shows this in its red message box.
            return to_route('login')->with(GoogleController::ERROR_KEY, 'This account is disabled. Please contact us.');
        }

        return $next($request);
    }
}

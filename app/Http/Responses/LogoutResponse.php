<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;
use Laravel\Fortify\Fortify;

/**
 * After logging out: to the home page, and the pages Inertia kept in the browser's history
 * are cleared. Without this, Back could show the last account's pages again, and opening
 * one would save it as the next login's "intended" page.
 */
class LogoutResponse implements LogoutResponseContract
{
    public function toResponse($request): JsonResponse|RedirectResponse
    {
        if ($request->wantsJson()) {
            return new JsonResponse('', 204);
        }

        Inertia::clearHistory();

        return redirect(Fortify::redirects('logout', '/'));
    }
}

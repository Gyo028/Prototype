<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use App\Http\Controllers\Owner\DesignProposalController as OwnerDesignProposalController;
use App\Models\Customer;
use App\Services\InAppNotifications;
use App\Services\ProjectReviews;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
                // Picks the layout on pages every role has (My Profile, Notifications).
                'role' => $request->user()?->role?->value,
            ],
            // Customers only: false until My Profile has a contact number (the dot on "My Profile").
            'customerProfileComplete' => fn () => $request->user()?->role === Role::Customer
                ? (bool) Customer::query()->where('user_id', $request->user()->id)->first()?->isComplete()
                : null,
            // Owner only: design proposals waiting for their review (the count beside Projects).
            // Unread notifications: the count beside Notifications in the sidebar (every role).
            'notificationsUnread' => fn () => $request->user() ? app(InAppNotifications::class)->unreadCount($request->user()) : null,
            // Completed projects the customer hasn't rated yet: the count beside Ratings & Reviews.
            'customerReviewsWaiting' => fn () => $request->user()?->role === Role::Customer ? app(ProjectReviews::class)->waitingCount((int) $request->user()->id) : null,
            'ownerWaiting' => fn () => $request->user()?->role === Role::Owner ? OwnerDesignProposalController::waitingCount() : null,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}

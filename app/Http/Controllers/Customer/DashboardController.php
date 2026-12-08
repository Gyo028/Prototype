<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\CustomerDashboard;
use App\Services\VenuePlaces;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Customer > Dashboard: the next event, what needs the customer, what's coming
 * up and what happened lately, across all of their projects (CustomerDashboard).
 *
 * A customer without a contact number yet (signed up with Google) gets the welcome
 * dialog (by itself on the first visit) and a reminder; saving goes through My Profile's
 * update (ProfileController::update).
 *
 * The welcome line comes with the page. The countdown, Needs action and Upcoming
 * read every project's steps, so they are deferred: the browser fetches them in a
 * second request right after the page appears, with skeletons until then.
 */
class DashboardController extends Controller
{
    public function __construct(private CustomerDashboard $dashboard) {}

    public function index(Request $request): Response
    {
        $customer = Customer::query()->where('user_id', $request->user()->id)->first();
        $hasRequests = $customer !== null && $customer->serviceRequests()->exists();

        // Worked out once, on the second request, for all four panels.
        $data = null;
        $dataOf = function () use (&$data, $customer) {
            return $data ??= $this->dashboard->for($customer);
        };

        // A customer with no requests yet gets the getting-started page: nothing to defer.
        $panel = fn (string $key, mixed $empty) => $hasRequests
            ? Inertia::defer(fn () => $dataOf()[$key], 'dashboard')
            : $empty;

        return Inertia::render('customer/dashboard', [
            // No contact number yet (e.g. signed up with Google): the setup card, before the first request.
            'profileMissing' => ! $customer?->isComplete(),
            'setup' => $customer?->isComplete() ? null : [
                'firstName' => (string) $customer?->first_name,
                'lastName' => (string) $customer?->last_name,
                'email' => (string) $request->user()->email,
                'companyName' => (string) $customer?->company_name,
                'address' => (string) $customer?->address,
                'addressSearch' => VenuePlaces::enabled(),
            ],
            // The first visit after a Google sign-up: the welcome dialog opens by itself.
            'welcome' => (bool) $request->session()->get(GoogleController::WELCOME_KEY, false),
            'firstName' => $customer?->first_name,
            'hasRequests' => $hasRequests,
            'countdown' => $panel('countdown', null),
            'actions' => $panel('actions', []),
            'pending' => $panel('pending', []),
            'upcoming' => $panel('upcoming', []),
        ]);
    }
}

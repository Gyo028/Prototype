<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\ProfileRequest;
use App\Models\Customer;
use App\Services\Contracts;
use App\Services\StaffNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Customer > My Profile: name (with an optional middle name or initial),
 * contact number, company and address.
 *
 * Registration asks only for the name, email and password, so a new customer
 * lands here (from the dashboard or the service request page) to add the
 * contact number before sending their first request. The email is shown but
 * cannot be changed here. Saving a new name, contact number or address
 * reissues any contract that is waiting for the customer's signature, so it
 * shows the corrected details.
 */
class ProfileController extends Controller
{
    public function edit(Request $request): Response
    {
        $user = $request->user();
        $customer = Customer::query()->where('user_id', $user->id)->first();

        // Accounts made before the profile was created at registration have no row yet.
        [$first, $last] = $customer
            ? [$customer->first_name, $customer->last_name]
            : array_pad(explode(' ', (string) $user->name, 2), 2, '');

        return Inertia::render('customer/profile', [
            'profile' => [
                'firstName' => $first,
                'middleName' => (string) $customer?->middle_name,
                'lastName' => $last,
                'email' => $user->email,
                'contactNumber' => (string) $customer?->contact_number,
                'companyName' => (string) $customer?->company_name,
                'address' => (string) $customer?->address,
            ],
            'complete' => (bool) $customer?->isComplete(),
        ]);
    }

    public function update(ProfileRequest $request, Contracts $contracts, StaffNotifier $notifier): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validated();
        $wasComplete = (bool) Customer::query()->where('user_id', $user->id)->first()?->isComplete();

        $customer = DB::transaction(function () use ($user, $data) {
            $customer = Customer::query()->updateOrCreate(['user_id' => $user->id], $data);

            // The account name (emails, staff screens) follows the profile.
            $user->forceFill(['name' => $customer->full_name])->save();

            return $customer;
        });

        $reissued = $wasComplete ? $contracts->refreshForCustomer($customer) : collect();

        foreach ($reissued as $contract) {
            $notifier->contractReissued($contract->project, $contract);
        }

        if ($reissued->isNotEmpty()) {
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Profile updated. Your contract now shows your new details. Please review and sign it.']);

            return to_route('customer.projects.show', $reissued->first()->project_id);
        }

        if (! $wasComplete) {
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Profile saved. You can now send a service request.']);

            return to_route('customer.dashboard');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Profile updated.']);

        return to_route('customer.profile');
    }
}

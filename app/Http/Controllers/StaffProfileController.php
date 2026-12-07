<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Http\Requests\Customer\ProfileRequest as CustomerProfileRequest;
use App\Models\Customer;
use App\Models\Employee;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * My Profile for every staff role (/{role}/profile), opened from the user in the top bar.
 * Laid out like the customer's: the name, the sign-in email (shown, not changed here) and,
 * for staff with an employee record, the contact number. The name and contact number are
 * the ones printed on work orders and contracts. Owner and Technical Admin accounts have no
 * employee record, so only their name is kept (on the account).
 */
class StaffProfileController extends Controller
{
    public function edit(Request $request): Response
    {
        $user = $request->user();
        $employee = Employee::query()->with('position')->where('user_id', $user->id)->first();

        [$first, $last] = $employee
            ? [$employee->first_name, $employee->last_name]
            : array_pad(explode(' ', (string) $user->name, 2), 2, '');

        return Inertia::render('shared/profile', [
            'profile' => [
                'firstName' => $first,
                'lastName' => $last,
                'email' => $user->email,
                'contactNumber' => $employee?->contact_number,
                'position' => $employee?->position?->position_name ?? $user->role?->label(),
                'hasEmployeeRecord' => $employee !== null,
            ],
            'updateUrl' => '/'.self::prefix($user->role).'/profile',
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $employee = Employee::query()->where('user_id', $user->id)->first();

        $request->merge([
            'first_name' => trim((string) $request->input('first_name')),
            'last_name' => trim((string) $request->input('last_name')),
            'contact_number' => Customer::normalizeMobile($request->input('contact_number')),
        ]);

        $data = $request->validate([
            'first_name' => ['bail', 'required', 'string', 'max:50'],
            'last_name' => ['bail', 'required', 'string', 'max:50'],
            'contact_number' => $employee ? ['bail', 'required', 'string', 'regex:'.CustomerProfileRequest::MOBILE] : ['nullable'],
        ], [
            'required' => 'Please fill out this field.',
            'first_name.max' => 'Keep it to 50 characters or fewer.',
            'last_name.max' => 'Keep it to 50 characters or fewer.',
            'contact_number.regex' => 'Enter a valid mobile number (09XXXXXXXXX or +639XXXXXXXXX).',
        ]);

        DB::transaction(function () use ($user, $employee, $data) {
            $employee?->update([
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'contact_number' => $data['contact_number'],
            ]);

            // The account name (top bar, emails, staff screens) follows the profile.
            $user->forceFill(['name' => $data['first_name'].' '.$data['last_name']])->save();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Profile updated.']);

        return back();
    }

    /** The role's section in the URL, e.g. project-manager. */
    public static function prefix(?Role $role): string
    {
        return str_replace('_', '-', $role?->value ?? 'customer');
    }
}

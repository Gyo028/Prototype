<?php

namespace App\Http\Controllers\Bookkeeper;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Services\BookkeeperFinance;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The Bookkeeper's dashboard: cash flow, project finances and outstanding balances. */
class DashboardController extends Controller
{
    public function index(Request $request, BookkeeperFinance $finance): Response
    {
        // The employee record's name, or the account name if there is none.
        $user = $request->user();
        $name = Employee::query()->where('user_id', $user->id)->first()?->full_name ?? $user->name;

        return Inertia::render('bookkeeper/dashboard', ['userName' => $name] + $finance->dashboard());
    }
}
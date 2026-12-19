<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Services\OwnerDashboard;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Owner > Dashboard: cash flow, costs, cash in by bill type and collections for a month,
 * quarter or year, plus projects by stage and customer feedback (OwnerDashboard).
 *
 * The header and the period picker come with the page; the figures come right after it
 * (deferred), with placeholders while they load. Changing the period reloads only them.
 */
class DashboardController extends Controller
{
    public function index(Request $request, OwnerDashboard $dashboard): Response
    {
        $period = $dashboard->period($request->query('period_type'), $request->query('period'));

        return Inertia::render('owner/dashboard', [
            'name' => $request->user()->name,
            'period' => [...$period, 'label' => $dashboard->label($period['type'], $period['value'])],
            'periods' => fn () => $dashboard->periods(),
            'finances' => Inertia::defer(fn () => $dashboard->finances($period)),
            'projectStages' => Inertia::defer(fn () => $dashboard->projects()),
            'feedback' => Inertia::defer(fn () => $dashboard->feedback(), 'feedback'),
        ]);
    }
}

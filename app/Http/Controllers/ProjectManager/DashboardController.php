<?php

namespace App\Http\Controllers\ProjectManager;

use App\Http\Controllers\Controller;
use App\Services\ProjectManagerDashboard;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Project Manager > Dashboard: this week's schedule, the request pipeline for a month or a
 * quarter, unpaid bills, coming deadlines and the ongoing projects (ProjectManagerDashboard).
 *
 * The header and the pipeline's period come with the page; the panels come right after it
 * (deferred). Changing the pipeline's period reloads only the pipeline.
 */
class DashboardController extends Controller
{
    public function index(Request $request, ProjectManagerDashboard $dashboard): Response
    {
        $period = $dashboard->period($request->query('period_type'), $request->query('period'));

        return Inertia::render('project-manager/dashboard', [
            'name' => $request->user()->name,
            'period' => $period,
            'periods' => fn () => $dashboard->periods(),
            'pipeline' => Inertia::defer(fn () => $dashboard->pipeline($period)),
            'week' => Inertia::defer(fn () => $dashboard->week(), 'overview'),
            'unpaidBills' => Inertia::defer(fn () => $dashboard->unpaidBills(), 'overview'),
            'deadlines' => Inertia::defer(fn () => $dashboard->deadlines(), 'overview'),
            'ongoing' => Inertia::defer(fn () => $dashboard->ongoing(), 'overview'),
        ]);
    }
}

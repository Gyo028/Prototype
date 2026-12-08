<?php

namespace App\Http\Controllers\ProjectManager;

use App\Http\Controllers\Controller;
use App\Services\CalendarMilestones;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Project Manager > Calendar: a month of every project's milestones (the event,
 * consultations, ocular visits, fabrication and installation). ?month=YYYY-MM picks the
 * month; a milestone opens its project.
 */
class CalendarController extends Controller
{
    public function index(Request $request, CalendarMilestones $milestones): Response
    {
        $month = CalendarMilestones::month($request->query('month'));

        return Inertia::render('project-manager/calendar', [
            'month' => $month->format('Y-m'),
            'milestones' => $milestones->forMonth($month),
        ]);
    }
}

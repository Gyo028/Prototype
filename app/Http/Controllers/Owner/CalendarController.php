<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Services\CalendarMilestones;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Owner > Calendar: the same milestones as the Project Manager's calendar, read-only. */
class CalendarController extends Controller
{
    public function index(Request $request, CalendarMilestones $milestones): Response
    {
        $month = CalendarMilestones::month($request->query('month'));

        return Inertia::render('owner/calendar', [
            'month' => $month->format('Y-m'),
            'milestones' => $milestones->forMonth($month),
        ]);
    }
}

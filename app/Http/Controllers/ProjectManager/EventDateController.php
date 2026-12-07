<?php

namespace App\Http\Controllers\ProjectManager;

use App\Http\Controllers\Controller;
use App\Models\EventDateChange;
use App\Models\Project;
use App\Services\EventDates;
use App\Services\ProjectNotices;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Project Manager > Projects > Move event date. The new date is agreed with the customer
 * first; the move is recorded with its reason and the customer is emailed (EventDates).
 */
class EventDateController extends Controller
{
    public function update(Request $request, Project $project, EventDates $dates): RedirectResponse
    {
        $project->loadMissing('serviceRequest');
        $custom = $project->serviceRequest->isCustom();

        $data = $request->validate([
            'startDate' => ['required', 'date_format:Y-m-d'],
            'endDate' => $custom ? ['required', 'date_format:Y-m-d', 'after_or_equal:startDate'] : ['nullable'],
            'startTime' => $custom ? ['nullable'] : ['required', 'date_format:H:i'],
            'endTime' => $custom ? ['nullable'] : ['required', 'date_format:H:i', 'after:startTime'],
            'reason' => ['required', 'string', 'max:'.EventDates::REASON_MAX],
        ], [
            'startDate.*' => 'Choose the new event date.',
            'endDate.*' => 'Choose the last day of the event.',
            'startTime.*' => 'Choose the start time.',
            'endTime.after' => 'The end time must be after the start time.',
            'endTime.*' => 'Choose the end time.',
            'reason.required' => 'Give the reason for moving the event.',
            'reason.max' => 'The reason can be up to '.EventDates::REASON_MAX.' characters.',
        ]);

        // A standard event keeps its length in days; a custom project gives its own range.
        $end = $custom ? $data['endDate'] : self::sameLength($project, $data['startDate']);

        $change = $dates->move(
            $project,
            $data['startDate'],
            $end,
            $custom ? null : $data['startTime'],
            $custom ? null : $data['endTime'],
            $data['reason'],
            $request->user(),
        );

        ProjectNotices::eventMoved($project->fresh(), $change);

        return back();
    }

    /** The new last day, keeping the event's number of days. */
    private static function sameLength(Project $project, string $start): string
    {
        $request = $project->serviceRequest;
        $days = (int) $request->start_date->diffInDays($request->end_date ?? $request->start_date);

        return Carbon::parse($start)->addDays($days)->toDateString();
    }

    /**
     * The latest move, for the project pages, or null.
     *
     * @return array<string, string>|null
     */
    public static function latest(Project $project): ?array
    {
        $change = $project->eventDateChanges->last();

        return $change ? [
            'from' => EventDateChange::range($change->old_start_date, $change->old_end_date),
            'to' => EventDateChange::range($change->new_start_date, $change->new_end_date),
            'reason' => $change->reason,
            'at' => $change->changed_at->toIso8601String(),
        ] : null;
    }
}

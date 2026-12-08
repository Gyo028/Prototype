<?php

namespace App\Services;

use App\Mail\CustomerNoticeMail;
use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;

/**
 * The evening before an ocular visit (6:00 PM, routes/console.php), both sides are reminded:
 *  - the customer, for a confirmed visit: the date, the 2-hour time and the venue, with a
 *    note to have someone there, and a button to their project page;
 *  - the project's Project Manager: the same, with the customer's contact number, and a
 *    nudge when the visit is still waiting for their confirmation (StaffNotifier).
 * Runs once a day, so each booking gets one reminder.
 */
class OcularVisitReminders
{
    public function __construct(private StaffNotifier $notifier) {}

    /** Sends the reminders for tomorrow's ocular visits. Returns how many visits. */
    public function sendForTomorrow(): int
    {
        $tomorrow = now(OcularVisitScheduler::TIMEZONE)->addDay()->toDateString();

        $visits = ProjectSchedule::query()
            ->where('schedule_type', ProjectSchedule::TYPE_OCULAR_VISIT)
            ->whereIn('schedule_status', ProjectSchedule::ACTIVE_STATUSES)
            ->whereDate('start_datetime', $tomorrow)
            ->whereHas('project', fn ($q) => $q->whereIn('current_status_id', [
                ProjectStatus::idFor(ProjectStatus::BOOKED),
                ProjectStatus::idFor(ProjectStatus::SITE_ASSESSMENT),
            ]))
            ->with(['project.serviceRequest.customer.user'])
            ->orderBy('start_datetime')
            ->get();

        foreach ($visits as $visit) {
            $project = $visit->project;
            $request = $project->serviceRequest;
            $first = trim((string) $request->customer?->first_name);

            // Still pending: only our team is reminded, to confirm or move it today.
            if ($visit->schedule_status === ProjectSchedule::STATUS_PENDING) {
                $this->notifier->ocularVisitTomorrow($project, $visit);

                continue;
            }

            ProjectNotices::send($request->customer?->user?->email, new CustomerNoticeMail(
                subjectLine: 'Your ocular visit is tomorrow at '.$visit->start_datetime->format('g:i A').' · '.$request->request_code,
                tone: CustomerNoticeMail::TONE_WARNING,
                badge: 'Reminder',
                heading: 'Your ocular visit is tomorrow',
                firstName: $first !== '' ? $first : 'there',
                intro: 'this is a reminder that our team visits your venue tomorrow to check the space. Please make sure someone can let us in, and that the venue knows we are coming.',
                rows: [
                    ['Date', $visit->start_datetime->format('l, F j, Y')],
                    ['Time', $visit->start_datetime->format('g:i A').' – '.$visit->end_datetime->format('g:i A')],
                    ['Venue', (string) $request->venue],
                    ['Request', (string) $request->request_code],
                ],
                buttonText: 'View my project',
                buttonUrl: route('customer.projects.show', $project),
                why: 'You got this because you booked an ocular visit.',
            ));

            $this->notifier->ocularVisitTomorrow($project, $visit);
        }

        return $visits->count();
    }
}

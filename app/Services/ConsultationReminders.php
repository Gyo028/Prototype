<?php

namespace App\Services;

use App\Mail\CustomerNoticeMail;
use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;

/**
 * The evening before a consultation (6:00 PM, routes/console.php), both sides are reminded:
 *  - the customer: the date, time and how to meet (the place, or the meeting link once our
 *    team has sent it), with a button to their project page;
 *  - the project's Project Manager: the same, with the customer's contact number (StaffNotifier).
 * Runs once a day, so each booking gets one reminder; a booking made after 6:00 PM for the
 * next day gets none (the customer has just booked it).
 */
class ConsultationReminders
{
    public function __construct(private StaffNotifier $notifier) {}

    /** Sends the reminders for tomorrow's consultations. Returns how many consultations. */
    public function sendForTomorrow(): int
    {
        $tomorrow = now(ConsultationScheduler::TIMEZONE)->addDay()->toDateString();

        $bookings = ProjectSchedule::query()
            ->where('schedule_type', ProjectSchedule::TYPE_CONSULTATION)
            ->whereIn('schedule_status', ProjectSchedule::ACTIVE_STATUSES)
            ->whereDate('start_datetime', $tomorrow)
            ->whereHas('project', fn ($q) => $q->where('current_status_id', ProjectStatus::idFor(ProjectStatus::CONSULTATION)))
            ->with(['project.serviceRequest.customer.user', 'project.serviceRequest.eventType'])
            ->orderBy('start_datetime')
            ->get();

        foreach ($bookings as $booking) {
            $project = $booking->project;
            $request = $project->serviceRequest;
            $online = $booking->meeting_mode === ProjectSchedule::MODE_ONLINE;
            $first = trim((string) $request->customer?->first_name);
            $time = $booking->start_datetime->format('g:i A').' – '.$booking->end_datetime->format('g:i A');

            ProjectNotices::send($request->customer?->user?->email, new CustomerNoticeMail(
                subjectLine: 'Your consultation is tomorrow at '.$booking->start_datetime->format('g:i A').' · '.$request->request_code,
                tone: CustomerNoticeMail::TONE_WARNING,
                badge: 'Reminder',
                heading: 'Your consultation is tomorrow',
                firstName: $first !== '' ? $first : 'there',
                intro: $online
                    ? ($booking->meeting_link
                        ? 'this is a reminder of your 1-hour consultation with our team tomorrow. Join with the meeting link below.'
                        : 'this is a reminder of your 1-hour consultation with our team tomorrow. Our team will send you the meeting link before it starts.')
                    : 'this is a reminder of your 1-hour consultation with our team tomorrow. See you there!',
                rows: array_values(array_filter([
                    ['Date', $booking->start_datetime->format('l, F j, Y')],
                    ['Time', $time],
                    ['Meeting', $online ? 'Online' : 'Face to face'],
                    $online && $booking->meeting_link ? ['Meeting link', $booking->meeting_link] : null,
                    ! $online && $booking->meeting_place ? ['Place', $booking->meeting_place] : null,
                    ['Request', (string) $request->request_code],
                ])),
                buttonText: 'View my project',
                buttonUrl: route('customer.projects.show', $project),
                why: 'You got this because you booked a consultation.',
            ));

            $this->notifier->consultationTomorrow($project, $booking);
        }

        return $bookings->count();
    }
}

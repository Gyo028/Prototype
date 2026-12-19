<?php

namespace App\Http\Controllers\ProjectManager;

use App\Http\Controllers\Controller;
use App\Mail\MeetingLinkMail;
use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Services\InAppNotifications;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The meeting link of an online consultation. When the customer books an online
 * consultation, the Project Manager pastes the meeting link (e.g. Google Meet) and sends it.
 * The link is saved on the booking (project_schedules.meeting_link) and emailed to the
 * customer; it is not required before recording the outcome.
 *
 * Once sent, the link is guarded against a second email going out by accident:
 *   - a changed link is sent only when it differs from the one already sent;
 *   - the same link is sent again only when asked for on purpose (resend);
 *   - nothing is sent again within a minute of the last email (a double click).
 */
class MeetingLinkController extends Controller
{
    public const LINK_MAX = 500;

    /** Seconds after an email before the link can be emailed again. */
    public const RESEND_WAIT = 60;

    public function send(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate([
            'link' => ['required', 'url:https', 'max:'.self::LINK_MAX],
            'resend' => ['sometimes', 'boolean'],
        ], [
            'link.required' => 'Paste the meeting link.',
            'link.url' => 'Enter a valid meeting link that starts with https://.',
            'link.max' => 'The link can be up to '.self::LINK_MAX.' characters.',
        ]);

        $booking = $project->schedules()
            ->where('schedule_type', ProjectSchedule::TYPE_CONSULTATION)
            ->whereIn('schedule_status', ProjectSchedule::ACTIVE_STATUSES)
            ->first();

        if ($booking === null) {
            throw ValidationException::withMessages(['link' => 'There is no booked consultation.']);
        }
        if ($booking->meeting_mode !== ProjectSchedule::MODE_ONLINE) {
            throw ValidationException::withMessages(['link' => 'The customer booked a face-to-face consultation.']);
        }

        $email = $project->serviceRequest?->customer?->user?->email;
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['link' => 'The customer has no email address.']);
        }

        $link = trim($data['link']);
        $resend = (bool) ($data['resend'] ?? false);
        $previous = $booking->meeting_link ?: null;

        if ($previous !== null && $link === $previous && ! $resend) {
            throw ValidationException::withMessages(['link' => 'This is the same link you already sent.']);
        }
        if ($resend && $link !== $previous) {
            throw ValidationException::withMessages(['link' => 'The link was changed. Send it as a new link instead.']);
        }
        if ($booking->meeting_link_sent_at !== null && $booking->meeting_link_sent_at->gt(now()->subSeconds(self::RESEND_WAIT))) {
            throw ValidationException::withMessages(['link' => 'The link was just emailed. Wait a minute before sending it again.']);
        }

        // Emailed first; saved only once the email went out.
        try {
            Mail::to($email)->send(new MeetingLinkMail([
                'customer' => $project->serviceRequest->customer->full_name,
                'project' => (string) $project->project_code,
                'when' => $booking->start_datetime->format('l, M j, Y g:i A'),
                'link' => $link,
                'changed' => $previous !== null && $link !== $previous,
                'manager' => $project->projectManager?->full_name ?? 'Project Manager',
            ]));
        } catch (Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['link' => 'The email could not be sent. Check the mail settings and try again.']);
        }

        $booking->update(['meeting_link' => $link, 'meeting_link_sent_at' => now()]);

        app(InAppNotifications::class)->notify(
            $project->serviceRequest->customer->user,
            $previous !== null && $link !== $previous ? 'Your consultation has a new meeting link' : 'Your consultation meeting link is ready',
            'Join online on '.$booking->start_datetime->format('l, M j, Y g:i A').'. The link is in your email and on your project page.',
            "/customer/projects/{$project->project_id}",
            'schedule',
        );

        return back();
    }

    /**
     * How and where the booked consultation is held, for the consultation step.
     *
     * @return array{mode: string, place: string|null, link: string|null, sentAt: string|null}
     */
    public static function page(ProjectSchedule $booking): array
    {
        return [
            'mode' => $booking->meeting_mode === ProjectSchedule::MODE_ONLINE ? 'Online' : 'Face to face',
            'place' => $booking->meeting_place ?: null, // face to face only
            'link' => $booking->meeting_link ?: null,
            'sentAt' => $booking->meeting_link_sent_at?->toIso8601String(),
        ];
    }
}
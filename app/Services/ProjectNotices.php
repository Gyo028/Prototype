<?php

namespace App\Services;

use App\Http\Controllers\Customer\RequestController as CustomerRequestController;
use App\Mail\NoticeMail;
use App\Models\Billing;
use App\Models\ProjectSchedule;
use App\Models\Project;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends the Project Manager side's email notices.
 * A notice is sent AFTER the action is saved, and a failed email never undoes the action:
 * it is logged in storage/logs/laravel.log instead (Claude's addition — the work order email,
 * #33, is different: there the email IS the action, so it must succeed first).
 */
class ProjectNotices
{
    /** The customer of the project, by email. Returns false when nothing was sent. */
    public static function toCustomer(Project $project, NoticeMail $mail): bool
    {
        $project->loadMissing('serviceRequest.customer.user');

        return self::send($project->serviceRequest?->customer?->user?->email, $mail);
    }

    public static function send(?string $email, NoticeMail $mail): bool
    {
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        try {
            Mail::to($email)->send($mail);

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /** "₱12,500.00" */
    public static function peso(float $amount): string
    {
        return '₱'.number_format($amount, 2);
    }
    /* ---------- Workflow notices ---------- */

    /** #16: the consultation outcome was recorded; when proceeding, the reservation bill was issued. */
    public static function consultationRecorded(Project $project): void
    {
        $project->loadMissing('serviceRequest.customer');
        $decision = (string) $project->customer_proceed_decision;
        $lines = ['Thank you for meeting with us. The outcome of your consultation has been recorded.'];
        $details = ['Project' => (string) $project->project_code, 'Decision' => match ($decision) {
            Project::DECISION_PROCEED => 'Proceed',
            Project::DECISION_HOLD => 'On hold',
            default => 'Do not proceed',
        }];

        // Event details agreed differently from the request, as "Guests: 80 → 90".
        $changes = CustomerRequestController::changesAtConsultation($project->serviceRequest) ?? [];
        $labels = ['date' => 'Event date', 'time' => 'Event time', 'venue' => 'Venue', 'guests' => 'Guests', 'budget' => 'Budget'];
        foreach ($changes as $key => $change) {
            $details[($labels[$key] ?? ucfirst($key)).' (updated)'] = $change['from'].' → '.$change['to'];
        }

        $fee = $project->billings()->where('billing_type', Billing::TYPE_RESERVATION_FEE)->latest('billing_id')->first();
        if ($decision === Project::DECISION_PROCEED && $fee) {
            $lines[] = 'Your reservation fee bill has been issued. Please log in and pay it to reserve your event date.';
            $details['Reservation fee'] = self::peso((float) $fee->amount);
            $details['Due date'] = $fee->due_date->format('M j, Y');
        }

        self::toCustomer($project, new NoticeMail(
            subjectLine: "Consultation outcome recorded · {$project->project_code}",
            heading: 'Your consultation outcome',
            greeting: 'Hi '.($project->serviceRequest?->customer?->full_name ?? 'there').',',
            lines: $lines,
            details: $details,
        ));
    }

    /** The signed contract was verified (execution starts) or rejected (resubmit with the remarks). */
    public static function contractReviewed(Project $project, bool $verified, ?string $remarks = null): void
    {
        $project->loadMissing('serviceRequest.customer');
        $details = ['Project' => (string) $project->project_code, 'Result' => $verified ? 'Verified' : 'Returned for correction'];
        if (! $verified && $remarks) {
            $details['Remarks'] = $remarks;
        }

        self::toCustomer($project, new NoticeMail(
            subjectLine: 'Your contract was '.($verified ? 'verified' : 'returned')." · {$project->project_code}",
            heading: $verified ? 'Your contract was verified' : 'Please resubmit your contract',
            greeting: 'Hi '.($project->serviceRequest?->customer?->full_name ?? 'there').',',
            lines: [$verified
                ? 'Your signed contract was verified. Project execution and scheduling are now underway; please log in to pay your bill.'
                : 'Your signed contract could not be verified. Please see the remarks, then sign and submit it again.'],
            details: $details,
        ));
    }

    /** #21: the Design Specialist was assigned to the project. */
    public static function designerAssigned(Project $project): void
    {
        $project->loadMissing(['designSpecialist.user', 'serviceRequest']);
        $designer = $project->designSpecialist;

        self::send($designer?->email ?: $designer?->user?->email, new NoticeMail(
            subjectLine: "New project assigned · {$project->project_code}",
            heading: 'You have a new project',
            greeting: 'Hi '.($designer?->full_name ?? 'Design Specialist').',',
            lines: ['You were assigned to design this project. Please log in to review it and prepare the design proposal.'],
            details: [
                'Project' => (string) $project->project_code,
                'Event date' => $project->serviceRequest?->start_date?->format('M j, Y') ?? '—',
                'Venue' => (string) $project->serviceRequest?->venue,
            ],
        ));
    }

    /** The Project Manager returned the design proposal for revision (a new revision cycle). */
    public static function revisionRequested(Project $project, string $remarks, string $by = 'The Project Manager'): void
    {
        $project->loadMissing('designSpecialist.user');
        $designer = $project->designSpecialist;

        self::send($designer?->email ?: $designer?->user?->email, new NoticeMail(
            subjectLine: "Design revision requested · {$project->project_code}",
            heading: 'A new revision cycle has begun',
            greeting: 'Hi '.($designer?->full_name ?? 'Design Specialist').',',
            lines: ["{$by} returned your design proposal for revision. Please revise and resubmit it."],
            details: ['Project' => (string) $project->project_code, 'Revision remarks' => $remarks],
        ));
    }

    /* ---------- Project status ---------- */

    /** Workflow: the customer is told when fabrication is done, and when installation is done (the project is completed). */
    public static function phaseDone(Project $project, string $phase): void
    {
        $project->loadMissing('serviceRequest.customer');
        $completed = $phase === ProjectSchedule::TYPE_INSTALLATION;

        self::toCustomer($project, new NoticeMail(
            subjectLine: ($completed ? 'Your project is completed' : 'Fabrication is done')." · {$project->project_code}",
            heading: $completed ? 'Your project is completed' : 'Fabrication is done',
            greeting: 'Hi '.($project->serviceRequest?->customer?->full_name ?? 'there').',',
            lines: [$completed
                ? 'The installation is done and your project is now marked as completed. Thank you for choosing us!'
                : 'The fabrication of your project is done. Installation is next.'],
            details: ['Project' => (string) $project->project_code, 'Status' => $completed ? 'Completed' : 'Installation'],
        ));
    }

    /** The cancellation notice to both Heads; the customer is notified too. */
    public static function projectCancelled(Project $project, string $remarks): void
    {
        $project->loadMissing(['serviceRequest.customer', 'schedules.assignedEmployee']);
        $details = ['Project' => (string) $project->project_code, 'Status' => 'Cancelled', 'Remarks' => $remarks];

        foreach ([ProjectSchedule::TYPE_FABRICATION, ProjectSchedule::TYPE_INSTALLATION] as $type) {
            $schedule = $project->schedules
                ->where('schedule_type', $type)
                ->where('schedule_status', '!=', ProjectSchedule::STATUS_CANCELLED)
                ->sortByDesc('schedule_id')
                ->first();
            $head = $schedule?->assignedEmployee;

            self::send($head?->email, new NoticeMail(
                subjectLine: "Project cancelled · {$project->project_code}",
                heading: 'Project cancelled',
                greeting: 'Hi '.($head?->full_name ?? 'Team Leader').',',
                lines: ['This project was cancelled. Please stop any work on it.'],
                details: $details,
            ));
        }

        self::toCustomer($project, new NoticeMail(
            subjectLine: "Your project was cancelled · {$project->project_code}",
            heading: 'Your project was cancelled',
            greeting: 'Hi '.($project->serviceRequest?->customer?->full_name ?? 'there').',',
            lines: ['Your project was cancelled. Please see the remarks below.'],
            details: $details,
        ));
    }

        /** Use Case Table 8 step 7 / Workflow 7: the customer is told when a phase is rescheduled. */
    public static function phaseRescheduled(Project $project, string $phase, CarbonInterface $start, CarbonInterface $end, string $reason): void
    {
        $project->loadMissing('serviceRequest.customer');
        $title = $phase === ProjectSchedule::TYPE_INSTALLATION ? 'Installation' : 'Fabrication';

        self::toCustomer($project, new NoticeMail(
            subjectLine: "{$title} rescheduled · {$project->project_code}",
            heading: "Your project's {$title} was rescheduled",
            greeting: 'Hi '.($project->serviceRequest?->customer?->full_name ?? 'there').',',
            lines: ["The {$title} of your project has new dates. Please see the details below."],
            details: [
                'Project' => (string) $project->project_code,
                'Phase' => $title,
                'New start date' => $start->format('M j, Y'),
                'New target date' => $end->format('M j, Y'),
                'Reason' => $reason,
            ],
        ));
    }

    /** The Head is reminded 2 days before the target completion date. */
    public static function deadlineReminder(ProjectSchedule $schedule): bool
    {
        $head = $schedule->assignedEmployee;
        $title = $schedule->schedule_type === ProjectSchedule::TYPE_INSTALLATION ? 'Installation' : 'Fabrication';
        $code = (string) $schedule->project->project_code;

        return self::send($head?->email, new NoticeMail(
            subjectLine: "Reminder: {$title} is due in ".DeadlineReminders::DAYS_BEFORE." days · {$code}",
            heading: "{$title} is due in ".DeadlineReminders::DAYS_BEFORE.' days',
            greeting: 'Hi '.($head?->full_name ?? 'Team Leader').',',
            lines: ["This is a reminder that the {$title} work for this project should be finished by the target date below."],
            details: [
                'Project' => $code,
                'Activity' => $schedule->activity ?? $title,
                'Start date' => $schedule->start_datetime->format('M j, Y'),
                'Target date' => $schedule->end_datetime->format('M j, Y'),
            ],
        ));
    }

    /* ---------- Ocular visit ---------- */

    /** "Friday, December 18, 2026 · 9:00 AM – 11:00 AM" */
    private static function visitTime(ProjectSchedule $visit): string
    {
        return $visit->start_datetime->format('l, F j, Y · g:i A').' – '.$visit->end_datetime->format('g:i A');
    }

    private static function hi(Project $project): string
    {
        return 'Hi '.($project->serviceRequest?->customer?->full_name ?? 'there').',';
    }

    /** Both site access documents were confirmed, so the visit is confirmed. */
    public static function ocularVisitConfirmed(Project $project, ProjectSchedule $visit): void
    {
        $project->loadMissing('serviceRequest.customer');

        self::toCustomer($project, new NoticeMail(
            subjectLine: "Your ocular visit is confirmed · {$project->project_code}",
            heading: 'Your ocular visit is confirmed',
            greeting: self::hi($project),
            lines: ['We checked your authorization letter and venue permit, and your ocular visit is now confirmed.'],
            details: ['Project' => (string) $project->project_code, 'When' => self::visitTime($visit), 'Venue' => (string) $project->serviceRequest?->venue],
        ));
    }

    /** One or both site access documents need to be uploaded again. @param list<string> $labels */
    public static function documentsReuploadRequested(Project $project, array $labels, string $reason): void
    {
        $project->loadMissing('serviceRequest.customer');

        self::toCustomer($project, new NoticeMail(
            subjectLine: "Please upload your site access documents again · {$project->project_code}",
            heading: 'Please upload a new file',
            greeting: self::hi($project),
            lines: [
                'We could not accept a site access document for your ocular visit. Please log in and upload a new file.',
                'Your visit stays pending until the new file is checked.',
            ],
            details: ['Project' => (string) $project->project_code, 'Upload again' => implode(' and ', $labels), 'Reason' => $reason],
        ));
    }

    /** The Project Manager moved the ocular visit. */
    public static function ocularVisitRescheduled(Project $project, ProjectSchedule $old, ProjectSchedule $new, string $reason): void
    {
        $project->loadMissing('serviceRequest.customer');

        self::toCustomer($project, new NoticeMail(
            subjectLine: "Your ocular visit was moved · {$project->project_code}",
            heading: 'Your ocular visit was moved',
            greeting: self::hi($project),
            lines: ['Our Project Manager moved your ocular visit to a new date and time.'],
            details: [
                'Project' => (string) $project->project_code,
                'New date' => self::visitTime($new),
                'Was' => self::visitTime($old),
                'Reason' => $reason,
            ],
        ));
    }

    /** The visit did not take place: the booking was closed and the customer books again. */
    public static function ocularVisitNotHeld(Project $project, ProjectSchedule $visit, string $remarks): void
    {
        $project->loadMissing('serviceRequest.customer');

        self::toCustomer($project, new NoticeMail(
            subjectLine: "Please book a new ocular visit · {$project->project_code}",
            heading: 'Please book a new ocular visit',
            greeting: self::hi($project),
            lines: ['Your ocular visit did not take place, so we closed the booking. Please log in and book a new date.'],
            details: ['Project' => (string) $project->project_code, 'Booked for' => self::visitTime($visit), 'Note' => $remarks],
        ));
    }

    /** The site assessment was recorded; the report is on the customer's project page. */
    public static function siteAssessmentRecorded(Project $project, ProjectSchedule $visit): void
    {
        $project->loadMissing('serviceRequest.customer');

        self::toCustomer($project, new NoticeMail(
            subjectLine: "Your ocular visit is done · {$project->project_code}",
            heading: 'Your ocular visit is done',
            greeting: self::hi($project),
            lines: [
                'Thank you for having us. The site assessment from your ocular visit is now on your project page.',
                'Next, our Design Specialist prepares your design proposal.',
            ],
            details: ['Project' => (string) $project->project_code, 'Visited' => self::visitTime($visit)],
        ));
    }
}

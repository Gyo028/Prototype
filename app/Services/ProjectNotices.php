<?php

namespace App\Services;

use App\Http\Controllers\Customer\RequestController as CustomerRequestController;
use App\Mail\NoticeMail;
use App\Enums\Role;
use App\Models\Billing;
use App\Models\Customer;
use App\Models\DesignProposal;
use App\Models\EventDateChange;
use App\Models\ProjectSchedule;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Throwable;

/**
 * Sends the Project Manager side's email notices.
 * A notice is sent after the action is saved, and a failed email never undoes the action:
 * it is logged in storage/logs/laravel.log, and the staff member who did the action is
 * warned on screen (the "mailWarning" flash) so they can reach the person another way.
 * The work order email is different: there the email is the action, so it must succeed first.
 */
class ProjectNotices
{
    /**
     * The customer of the project, by email and in the app (opening the project). Returns
     * false when the email was not sent.
     */
    public static function toCustomer(Project $project, NoticeMail $mail): bool
    {
        $project->loadMissing('serviceRequest.customer.user');
        $customer = $project->serviceRequest?->customer;

        return self::send($customer?->user?->email, $mail, $customer, "/customer/projects/{$project->project_id}");
    }

    /**
     * Sends one email, and leaves the same notice in the app for the person's account (if
     * they have one), opening $link when the email has no button. Returns false when the
     * email was not sent; the staff member on screen is then warned and the Technical
     * Admins are notified. Pass the customer when the email is theirs, so the warning gives
     * their contact details.
     */
    public static function send(?string $email, Mailable $mail, ?Customer $customer = null, ?string $link = null): bool
    {
        $inApp = app(InAppNotifications::class);
        $customer?->loadMissing('user');
        $inApp->fromMail($customer?->user ?? $inApp->userForEmail($email), $mail, $link);

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            self::warn($mail, null, $customer);

            return false;
        }

        try {
            Mail::to($email)->send($mail);

            return true;
        } catch (Throwable $e) {
            report($e);
            self::warn($mail, $email, $customer);
            $inApp->emailFailed(self::subjectOf($mail), $email);

            return false;
        }
    }

    private static function subjectOf(Mailable $mail): string
    {
        try {
            return method_exists($mail, 'envelope') ? (string) $mail->envelope()->subject : '';
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * Tells the staff member who did the action that its email did not go out. Only on a
     * staff request: scheduled reminders have no one to tell (they stay in the log), and
     * customers never see staff warnings.
     */
    private static function warn(Mailable $mail, ?string $email, ?Customer $customer): void
    {
        $user = request()->user();
        if (! request()->hasSession() || $user === null || $user->role === Role::Customer) {
            return;
        }

        $subject = method_exists($mail, 'envelope') ? (string) $mail->envelope()->subject : '';
        $what = $subject !== '' ? "The email \u{201C}{$subject}\u{201D}" : 'The email';

        if ($customer !== null) {
            $reach = array_values(array_filter([$email, $customer->contact_number]));
            $description = ($email === null ? 'The customer has no email address on file, so nothing was sent.' : "{$what} couldn't be sent.")
                .' They can still see the update in their account.'
                .($reach ? ' You can reach them at '.implode(' or ', $reach).'.' : '');
            $title = "Saved, but the customer wasn't emailed";
        } else {
            $description = $email === null ? 'There is no email address on file, so nothing was sent.' : "{$what} to {$email} couldn't be sent.";
            $title = "Saved, but the email wasn't sent";
        }

        Inertia::flash('mailWarning', ['title' => $title, 'description' => $description]);
    }

    /** "₱12,500.00" */
    public static function peso(float $amount): string
    {
        return '₱'.number_format($amount, 2);
    }
    /* ---------- Workflow notices ---------- */

    /** The consultation outcome was recorded; when proceeding, the reservation bill was issued. */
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

    /** The signed contract was verified (work starts) or not accepted (sign again, with the reason). */
    public static function contractReviewed(Project $project, bool $verified, ?string $remarks = null): void
    {
        $project->loadMissing('serviceRequest.customer');
        $details = ['Project' => (string) $project->project_code, 'Result' => $verified ? 'Verified' : 'Not accepted'];
        if (! $verified && $remarks) {
            $details['Reason'] = $remarks;
        }

        self::toCustomer($project, new NoticeMail(
            subjectLine: 'Your contract was '.($verified ? 'verified' : 'not accepted')." · {$project->project_code}",
            heading: $verified ? 'Your contract was verified' : 'Please sign your contract again',
            greeting: 'Hi '.($project->serviceRequest?->customer?->full_name ?? 'there').',',
            lines: [$verified
                ? 'Your signed contract was verified. Work on your project has started. Your final bill is due by the event day.'
                : 'Your signed contract could not be verified. Please see the reason below, then sign the new version.'],
            details: $details,
        ));
    }

    /** The Project Manager corrected the event details; a corrected contract is ready to sign. */
    public static function contractCorrected(Project $project): void
    {
        $project->loadMissing(['serviceRequest.customer', 'contracts']);
        $request = $project->serviceRequest;
        $version = $project->contracts->max('version_number');
        $time = fn (?string $t) => $t ? Carbon::createFromFormat('H:i', substr($t, 0, 5))->format('g:i A') : null;

        self::toCustomer($project, new NoticeMail(
            subjectLine: "Your contract was corrected · {$project->project_code}",
            heading: 'Your corrected contract is ready',
            greeting: 'Hi '.($request?->customer?->full_name ?? 'there').',',
            lines: ['We corrected the event details in your contract. Please log in to review and sign the new version.'],
            details: array_filter([
                'Project' => (string) $project->project_code,
                'Contract version' => (string) $version,
                'Venue' => $request?->venue,
                'Guests' => $request?->guest_count ? (string) $request->guest_count : null,
                'Event time' => $request?->event_start_time ? $time($request->event_start_time).' – '.$time($request->event_end_time) : null,
            ]),
        ));
    }

    /** The Design Specialist was assigned to the project. */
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
                'Proposal due' => self::deadlineText($project),
                'Event date' => $project->serviceRequest?->start_date?->format('M j, Y') ?? '—',
                'Venue' => (string) $project->serviceRequest?->venue,
            ],
        ));
    }

    /** The Project Manager set or changed the proposal deadline. */
    public static function designDeadlineSet(Project $project): void
    {
        $project->loadMissing('designSpecialist.user');
        $designer = $project->designSpecialist;

        self::send($designer?->email ?: $designer?->user?->email, new NoticeMail(
            subjectLine: "New proposal deadline · {$project->project_code}",
            heading: 'Your proposal deadline changed',
            greeting: 'Hi '.($designer?->full_name ?? 'Design Specialist').',',
            lines: ['The Project Manager set a new deadline for your next design proposal version.'],
            details: ['Project' => (string) $project->project_code, 'Proposal due' => self::deadlineText($project)],
        ));
    }

    /** A version was returned to the designer (by the Project Manager, the Owner or the customer). */
    public static function revisionRequested(Project $project, string $remarks, string $by = 'The Project Manager'): void
    {
        $project->loadMissing('designSpecialist.user');
        $designer = $project->designSpecialist;

        self::send($designer?->email ?: $designer?->user?->email, new NoticeMail(
            subjectLine: "Design revision requested · {$project->project_code}",
            heading: 'A new revision cycle has begun',
            greeting: 'Hi '.($designer?->full_name ?? 'Design Specialist').',',
            lines: ["{$by} returned your design proposal for revision. Please revise and resubmit it."],
            details: [
                'Project' => (string) $project->project_code,
                'Revision remarks' => $remarks,
                'Next version due' => $project->design_deadline ? self::deadlineText($project) : 'The Project Manager will set it',
            ],
        ));
    }

    /** The Project Manager approved a version: the Owner reviews it next. */
    public static function proposalAwaitingOwner(Project $project, DesignProposal $proposal): void
    {
        $owners = User::query()
            ->whereHas('userRole', fn ($q) => $q->where('name', Role::Owner->value))
            ->where(fn ($q) => $q->whereNull('account_status')->orWhere('account_status', User::STATUS_ACTIVE))
            ->pluck('email');

        foreach ($owners as $email) {
            self::send($email, new NoticeMail(
                subjectLine: "Design proposal for your review · {$project->project_code}",
                heading: 'A design proposal is waiting for you',
                greeting: 'Hi,',
                lines: ['The Project Manager approved this design proposal and finalized its quotation. Please review it so it can go to the customer.'],
                details: [
                    'Project' => (string) $project->project_code,
                    'Version' => (string) $proposal->version_number,
                    'Quotation' => self::peso((float) $proposal->quotation_amount),
                ],
            ));
        }
    }

    /** The Owner approved a version: the customer can review it now. */
    public static function proposalReadyForCustomer(Project $project, DesignProposal $proposal): void
    {
        self::toCustomer($project, new NoticeMail(
            subjectLine: "Your design proposal is ready · {$project->project_code}",
            heading: 'Your design proposal is ready',
            greeting: self::hi($project),
            lines: ['Your design proposal and its quotation are ready. Please log in to review them, then approve the proposal or ask for changes.'],
            details: [
                'Project' => (string) $project->project_code,
                'Version' => (string) $proposal->version_number,
                'Quotation' => self::peso((float) $proposal->quotation_amount),
            ],
        ));
    }

    /** Two days before the proposal deadline. Returns true when the email was sent. */
    public static function designDeadlineReminder(Project $project): bool
    {
        $designer = $project->designSpecialist;

        return self::send($designer?->email ?: $designer?->user?->email, new NoticeMail(
            subjectLine: 'Reminder: proposal due in '.DeadlineReminders::DAYS_BEFORE." days · {$project->project_code}",
            heading: 'Your design proposal is due soon',
            greeting: 'Hi '.($designer?->full_name ?? 'Design Specialist').',',
            lines: ['Your next design proposal version is due in '.DeadlineReminders::DAYS_BEFORE.' days. Please submit it on time.'],
            details: ['Project' => (string) $project->project_code, 'Proposal due' => self::deadlineText($project)],
        ));
    }

    /** "Thu, Dec 19, 2026" */
    private static function deadlineText(Project $project): string
    {
        return $project->design_deadline?->format('D, M j, Y') ?? '—';
    }

    /* ---------- Project status ---------- */

    /**
     * A stage is done: fabrication (installation is next) or installation (the project is
     * completed), with the Project Manager's note and a button to the project page, where
     * the photos are. On completion with the final bill unpaid, the email says how much is
     * due and by when, and the button opens the bill instead.
     */
    public static function phaseDone(Project $project, string $phase, ?string $note = null): void
    {
        $project->loadMissing(['serviceRequest.customer', 'billings.payments']);
        $completed = $phase === ProjectSchedule::TYPE_INSTALLATION;
        $finalBill = $completed ? $project->billings->firstWhere('billing_type', Billing::TYPE_FINAL_BILLING) : null;
        $unpaid = $finalBill !== null && ! app(Contracts::class)->finalBillPaid($project) ? $finalBill : null;

        $lines = [$completed
            ? 'The installation is done and your project is now marked as completed. Thank you for choosing us!'
            : 'The fabrication of your project is done. Installation is next.'];
        if ($unpaid) {
            $lines[] = 'Your final bill of ₱'.number_format((float) $unpaid->amount, 2).' is due by '.$unpaid->due_date->format('M j, Y').'.';
            $lines[] = 'Photos of the finished '.($completed ? 'set-up' : 'pieces').' are on your project page.';
        }

        $details = ['Project' => (string) $project->project_code, 'Status' => $completed ? 'Completed' : 'Installation'];
        if ($note !== null && trim($note) !== '') {
            $details['Note from our team'] = trim($note);
        }

        self::toCustomer($project, new NoticeMail(
            subjectLine: ($completed ? 'Your project is completed' : 'Fabrication is done')." · {$project->project_code}",
            heading: $completed ? 'Your project is completed' : 'Fabrication is done',
            greeting: 'Hi '.($project->serviceRequest?->customer?->full_name ?? 'there').',',
            lines: $lines,
            details: $details,
            buttonText: $unpaid ? 'Pay your final bill' : 'View the photos',
            buttonUrl: $unpaid ? url("/customer/billing/{$unpaid->billing_id}") : url("/customer/projects/{$project->project_id}"),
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

    /** The event moved to a later date: the customer gets the new date and the reason. */
    public static function eventMoved(Project $project, EventDateChange $change): void
    {
        $project->loadMissing(['serviceRequest.customer', 'billings']);
        $request = $project->serviceRequest;
        $time = fn (?string $t) => $t ? Carbon::createFromFormat('H:i', substr($t, 0, 5))->format('g:i A') : null;
        $finalBill = $project->billings->firstWhere('billing_type', Billing::TYPE_FINAL_BILLING);

        $details = array_filter([
            'Project' => (string) $project->project_code,
            'New date' => EventDateChange::range($change->new_start_date, $change->new_end_date),
            'Time' => ! $request->isCustom() && $request->event_start_time ? $time($request->event_start_time).' – '.$time($request->event_end_time) : null,
            'Previous date' => EventDateChange::range($change->old_start_date, $change->old_end_date),
            'Reason' => $change->reason,
            'Final bill due by' => $finalBill ? $change->new_end_date->format('M j, Y') : null,
        ]);

        self::toCustomer($project, new NoticeMail(
            subjectLine: "Your event date was moved · {$project->project_code}",
            heading: 'Your event has a new date',
            greeting: 'Hi '.($request?->customer?->full_name ?? 'there').',',
            lines: ['As agreed with you, your event was moved to a new date. Please see the details below.'],
            details: $details,
            buttonText: 'View your project',
            buttonUrl: url("/customer/projects/{$project->project_id}"),
        ));
    }

    /** The customer is told when a stage is rescheduled, with the new dates and the reason. */
    public static function phaseRescheduled(Project $project, string $phase, CarbonInterface $start, CarbonInterface $end, string $reason): void
    {
        $project->loadMissing('serviceRequest.customer');
        $title = $phase === ProjectSchedule::TYPE_INSTALLATION ? ($project->isDeliveryOnly() ? 'Delivery' : 'Installation') : 'Fabrication';

        self::toCustomer($project, new NoticeMail(
            subjectLine: "{$title} rescheduled · {$project->project_code}",
            heading: "Your project's {$title} was rescheduled",
            greeting: 'Hi '.($project->serviceRequest?->customer?->full_name ?? 'there').',',
            lines: ["The {$title} of your project has new dates. Please see the details below."],
            details: $phase === ProjectSchedule::TYPE_INSTALLATION ? [
                'Project' => (string) $project->project_code,
                'Phase' => $title,
                'New start date' => $start->format('M j, Y'),
                'New target date' => $end->format('M j, Y'),
                'Reason' => $reason,
            ] : [
                'Project' => (string) $project->project_code,
                'Phase' => $title,
                'New due date' => $end->format('M j, Y'),
                'Reason' => $reason,
            ],
        ));
    }

    /** The Head is reminded 2 days before the target completion date. */
    public static function deadlineReminder(ProjectSchedule $schedule): bool
    {
        $head = $schedule->assignedEmployee;
        $title = $schedule->schedule_type === ProjectSchedule::TYPE_INSTALLATION ? ($schedule->project->isDeliveryOnly() ? 'Delivery' : 'Installation') : 'Fabrication';
        $code = (string) $schedule->project->project_code;

        return self::send($head?->email, new NoticeMail(
            subjectLine: "Reminder: {$title} is due in ".DeadlineReminders::DAYS_BEFORE." days · {$code}",
            heading: "{$title} is due in ".DeadlineReminders::DAYS_BEFORE.' days',
            greeting: 'Hi '.($head?->full_name ?? 'Team Leader').',',
            lines: ["This is a reminder that the {$title} work for this project should be finished by the target date below."],
            details: [
                'Project' => $code,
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
            lines: ['Our team checked your booking, and your ocular visit is now confirmed. Please make sure someone can let us in at the venue.'],
            details: ['Project' => (string) $project->project_code, 'When' => self::visitTime($visit), 'Venue' => (string) $project->serviceRequest?->venue],
        ));
    }

    /** One or both site access documents need to be uploaded again. @param list<string> $labels */
    /** Our team asked for site access documents (missing, or a file that was not accepted). */
    public static function documentsRequested(Project $project, array $labels, string $reason): void
    {
        $project->loadMissing('serviceRequest.customer');

        self::toCustomer($project, new NoticeMail(
            subjectLine: "Please upload your site access documents · {$project->project_code}",
            heading: 'Please upload your site access documents',
            greeting: self::hi($project),
            lines: [
                'Our team needs the documents below for your ocular visit. Please log in and upload them.',
                'Your visit is confirmed once we have them.',
            ],
            details: ['Project' => (string) $project->project_code, 'Please upload' => implode(' and ', $labels), 'Reason' => $reason],
            buttonText: 'Upload documents',
            buttonUrl: route('customer.projects.show', $project),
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
            lines: ['Our team moved your ocular visit to a new date and time.'],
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
                'Next, our team prepares your design proposal.',
            ],
            details: ['Project' => (string) $project->project_code, 'Visited' => self::visitTime($visit)],
        ));
    }
}

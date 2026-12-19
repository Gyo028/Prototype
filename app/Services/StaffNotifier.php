<?php

namespace App\Services;

use App\Enums\Role;
use App\Http\Controllers\Customer\ProjectController;
use App\Mail\CustomerActionMail;
use App\Models\Billing;
use App\Models\Contract;
use App\Models\DesignProposal;
use App\Models\Employee;
use App\Models\Payment;
use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Models\ServiceRequest;
use App\Models\SiteAccessDocument;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Emails the staff member responsible when a customer does something.
 *
 *   New request                     → every active Project Manager (none is assigned yet)
 *   Consultation booked / moved / cancelled,
 *   ocular visit booked / moved,
 *   site access document uploaded,
 *   contract signed,
 *   payment sent, bill disputed     → the project's Project Manager
 *   Proposal approved               → the Project Manager and the Design Specialist
 *   Revision requested              → the Design Specialist and the Project Manager
 *   Design proposal submitted       → the project's Project Manager (sent by the Design Specialist)
 *
 * Emails go to the employee's own email (Employees page, set by the Technical
 * Admin), or their login email when that is blank. A recipient needs an active
 * login account, since the button opens a staff page; anyone else is skipped,
 * as is an archived employee. Emails are queued after the transaction commits, and a
 * failure to queue is reported, never thrown: the customer's action has
 * already been saved and must not fail because of an email.
 *
 * Each email also leaves the same notice in the recipient's Notifications (in the app).
 * The Bookkeeper gets payments received and projects closed, by email and in the app.
 */
class StaffNotifier
{
    public function __construct(private Billings $billings) {}

    /* ------------------------------------------------------------------ */
    /*  Request                                                            */
    /* ------------------------------------------------------------------ */

    public function requestSubmitted(ServiceRequest $r): void
    {
        $r->loadMissing(['customer', 'eventType', 'files']);
        $custom = $r->isCustom();
        $dates = $r->start_date->isSameDay($r->end_date)
            ? $r->start_date->format('M j, Y')
            : $r->start_date->format('M j').' – '.$r->end_date->format('M j, Y');

        $this->send($this->allProjectManagers(), fn (string $name) => new CustomerActionMail(
            subjectLine: 'New request · '.ProjectController::titleOf($r),
            kicker: 'Action needed · New request',
            heading: $this->customerName($r).' sent a new request',
            intro: ($custom ? 'a custom project' : 'an event styling request').' is waiting for review. Approve it to start the project, or reject it with remarks.',
            rows: array_values(array_filter([
                ['Request', ProjectController::requestCode($r)],
                [$custom ? 'Project' : 'Event', $custom ? (string) $r->project_title : ($r->eventType?->event_type_name ?? 'Event')],
                [$custom ? 'Dates' : 'Date', $dates],
                ['Venue', $r->venue],
                $r->guest_count ? ['Guests', (string) $r->guest_count] : null,
                ['Budget', $this->budget($r)],
                ['Reference files', (string) $r->files->count()],
            ])),
            quote: null,
            quoteLabel: null,
            button: 'Review the request',
            url: url("/project-manager/service-requests/{$r->service_request_id}"),
            recipientName: $name,
            why: "You got this because you're a Project Manager.",
        ));
    }

    /* ------------------------------------------------------------------ */
    /*  Consultation and ocular visit                                      */
    /* ------------------------------------------------------------------ */

    public function consultationBooked(Project $project, ProjectSchedule $s): void
    {
        $this->toProjectManager($project, [
            'subject' => 'Consultation booked',
            'kicker' => 'Consultation',
            'heading' => '%s booked a consultation',
            'intro' => 'a consultation for %s is booked and confirmed.',
            'rows' => $this->meetingRows($s),
            'button' => 'Open the project',
        ]);
    }

    public function consultationRescheduled(Project $project, ProjectSchedule $old, ProjectSchedule $new, string $reason): void
    {
        $this->toProjectManager($project, [
            'subject' => 'Consultation rescheduled',
            'kicker' => 'Consultation',
            'heading' => '%s moved their consultation',
            'intro' => 'the consultation for %s has a new date.',
            'rows' => [['Was', $this->when($old)], ...$this->meetingRows($new, 'Now')],
            'quote' => $reason,
            'quoteLabel' => 'Their reason',
            'button' => 'Open the project',
        ]);
    }

    public function consultationCancelled(Project $project, ProjectSchedule $old, string $reason): void
    {
        $this->toProjectManager($project, [
            'subject' => 'Consultation cancelled',
            'kicker' => 'Consultation',
            'heading' => '%s cancelled their consultation',
            'intro' => 'the consultation for %s was cancelled. They can book a new one from their project page.',
            'rows' => [['Was', $this->when($old)]],
            'quote' => $reason,
            'quoteLabel' => 'Their reason',
            'button' => 'Open the project',
        ]);
    }

    /** The evening before (ConsultationReminders): who, when and how, with the customer's number. */
    public function consultationTomorrow(Project $project, ProjectSchedule $s): void
    {
        $project->loadMissing('serviceRequest.customer');
        $contact = (string) $project->serviceRequest->customer?->contact_number;

        $this->toProjectManager($project, [
            'subject' => 'Consultation tomorrow, '.$s->start_datetime->format('g:i A'),
            'kicker' => 'Reminder · Consultation',
            'heading' => 'Consultation with %s tomorrow',
            'intro' => 'this is a reminder of tomorrow\'s consultation for %s.',
            'rows' => array_values(array_filter([
                ...$this->meetingRows($s),
                $s->meeting_mode === ProjectSchedule::MODE_ONLINE ? ['Meeting link', $s->meeting_link ?: 'Not sent yet'] : null,
                $contact !== '' ? ['Customer\'s number', $contact] : null,
            ])),
            'button' => 'Open the project',
        ]);
    }

    /** The evening before (OcularVisitReminders): when, where, the documents and the customer's number. */
    public function ocularVisitTomorrow(Project $project, ProjectSchedule $s): void
    {
        $project->loadMissing('serviceRequest.customer');
        $contact = (string) $project->serviceRequest->customer?->contact_number;
        $pending = $s->schedule_status === ProjectSchedule::STATUS_PENDING;

        $this->toProjectManager($project, [
            'subject' => 'Ocular visit tomorrow, '.$s->start_datetime->format('g:i A'),
            'kicker' => $pending ? 'Action needed · Ocular visit' : 'Reminder · Ocular visit',
            'heading' => 'Ocular visit for %s tomorrow',
            'intro' => $pending
                ? 'tomorrow\'s ocular visit for %s is still waiting for your confirmation. Confirm it or move it today.'
                : 'this is a reminder of tomorrow\'s ocular visit for %s.',
            'rows' => array_values(array_filter([
                ['Date', $this->when($s)],
                ['Venue', $project->serviceRequest->venue],
                ['Status', $pending ? 'Still waiting for your confirmation' : 'Confirmed'],
                $contact !== '' ? ['Customer\'s number', $contact] : null,
            ])),
            'button' => $pending ? 'Review the visit' : 'Open the project',
        ]);
    }

    public function ocularVisitBooked(Project $project, ProjectSchedule $s, int $documentsUploaded): void
    {
        $this->toProjectManager($project, [
            'subject' => 'Ocular visit booked',
            'kicker' => 'Action needed · Ocular visit',
            'heading' => '%s booked an ocular visit',
            'intro' => 'an ocular visit for %s is booked and waiting for you. Check the date and any documents, then confirm the visit or move it.',
            'rows' => [
                ['Date', $s->start_datetime->format('D, M j, Y')],
                ['Time', $this->time($s)],
                ['Venue', $project->serviceRequest->venue],
                ['Documents uploaded', "{$documentsUploaded} of 2 (optional)"],
            ],
            'button' => 'Review the visit',
        ]);
    }

    public function ocularVisitRescheduled(Project $project, ProjectSchedule $old, ProjectSchedule $new, string $reason): void
    {
        $this->toProjectManager($project, [
            'subject' => 'Ocular visit rescheduled',
            'kicker' => 'Action needed · Ocular visit',
            'heading' => '%s moved their ocular visit',
            'intro' => 'the ocular visit for %s has a new date. It is waiting for you: confirm it or move it.',
            'rows' => [['Was', $this->when($old)], ['Now', $this->when($new)], ['Venue', $project->serviceRequest->venue]],
            'quote' => $reason,
            'quoteLabel' => 'Their reason',
            'button' => 'Open the project',
        ]);
    }

    public function siteDocumentUploaded(Project $project, SiteAccessDocument $document): void
    {
        $label = SiteAccessDocument::TYPES[$document->document_type] ?? 'Site access document';

        $this->toProjectManager($project, [
            'subject' => "{$label} uploaded",
            'kicker' => 'Action needed · Site access documents',
            'heading' => '%s uploaded the '.mb_strtolower($label),
            'intro' => "the {$this->lower($label)} for %s is waiting for your review before the ocular visit.",
            'rows' => [['Document', $label], ['File', $document->file_name]],
            'button' => 'Review the document',
        ]);
    }

    /* ------------------------------------------------------------------ */
    /*  Proposal and contract                                              */
    /* ------------------------------------------------------------------ */

    public function proposalApproved(Project $project, DesignProposal $proposal): void
    {
        $rows = [
            ['Version', (string) $proposal->version_number],
            ['Final price', $this->peso((float) $proposal->quotation_amount)],
        ];

        $this->toProjectManager($project, [
            'subject' => 'Proposal approved',
            'kicker' => 'Proposal',
            'heading' => '%s approved the design proposal',
            'intro' => 'the proposal for %s is approved. The project moves on to the contract.',
            'rows' => $rows,
            'button' => 'Open the project',
        ]);

        $this->toDesignSpecialist($project, [
            'subject' => 'Proposal approved',
            'kicker' => 'Proposal',
            'heading' => '%s approved your design',
            'intro' => 'version '.$proposal->version_number.' of the proposal for %s is approved, so the design is final.',
            'rows' => $rows,
            'button' => 'Open the project',
        ]);
    }

    public function revisionRequested(Project $project, DesignProposal $proposal, string $comments): void
    {
        $base = [
            'subject' => 'Revision requested',
            'heading' => '%s asked for a revision',
            'rows' => [
                ['Version reviewed', (string) $proposal->version_number],
                ['Quotation', $this->peso((float) $proposal->quotation_amount)],
                ['Next version due', $project->design_deadline?->format('D, M j, Y') ?? 'The Project Manager will set it'],
            ],
            'quote' => $comments,
            'quoteLabel' => 'Their comments',
            'button' => 'Open the project',
        ];

        $this->toDesignSpecialist($project, $base + [
            'kicker' => 'Action needed · Proposal',
            'intro' => 'the customer of %s wants changes to version '.$proposal->version_number.'. Their comments are below.',
        ]);

        $this->toProjectManager($project, $base + [
            'kicker' => 'Proposal',
            'intro' => 'the customer of %s asked for changes to version '.$proposal->version_number.'. The Design Specialist was told too.',
        ]);
    }

    /** The Design Specialist submitted a version for the Project Manager's review. */
    public function proposalSubmitted(Project $project, DesignProposal $proposal): void
    {
        $proposal->loadMissing('designSpecialist', 'files');

        $this->toProjectManager($project, [
            'subject' => 'Design proposal submitted',
            'kicker' => 'Action needed · Proposal',
            'heading' => 'Version '.$proposal->version_number.' of the design is ready for your review',
            'intro' => 'the Design Specialist submitted the design proposal for %s. Review it and finalize the quotation, then approve it or return it for revision.',
            'rows' => [
                ['Version', (string) $proposal->version_number],
                ['Submitted by', $proposal->designSpecialist?->full_name ?? 'Design Specialist'],
                ['Quotation', $this->peso((float) $proposal->quotation_amount)],
                ['3D visualization', $proposal->files->contains('file_category', \App\Models\DesignProposalFile::CATEGORY_3D) || filled($proposal->external_link) ? 'Included' : 'None'],
            ],
            'button' => 'Review the proposal',
        ]);
    }

    public function contractSigned(Project $project, Contract $contract): void
    {
        $contract->refresh();

        $this->toProjectManager($project, [
            'subject' => 'Contract signed',
            'kicker' => 'Action needed · Contract',
            'heading' => '%s signed the contract',
            'intro' => 'the contract for %s is signed and waiting for you to verify it. Work starts once it is verified.',
            'rows' => array_values(array_filter([
                ['Contract', $contract->code().' · version '.$contract->version_number],
                ['Signed', $contract->sign_method === Contract::METHOD_ELECTRONIC ? 'Electronically' : 'Uploaded a signed copy'],
                $contract->signed_at ? ['On', $contract->signed_at->format('M j, Y · g:i A')] : null,
                ['Contract price', $this->peso((float) ($contract->contract_data['quotation']['total'] ?? 0))],
            ])),
            'button' => 'Verify the contract',
        ]);
    }

    /** The customer reported a wrong detail in the unsigned contract. */
    public function contractCorrectionRequested(Project $project, Contract $contract): void
    {
        $this->toProjectManager($project, [
            'subject' => 'Contract correction requested',
            'kicker' => 'Action needed · Contract',
            'heading' => '%s reported a problem in the contract',
            'intro' => 'the customer found a wrong detail in the contract for %s. Correct the event details, or reply to the customer if nothing needs to change.',
            'rows' => [['Contract', $contract->code().' · version '.$contract->version_number]],
            'quote' => $contract->correction_note,
            'quoteLabel' => 'What the customer reported',
            'button' => 'Open the contract',
        ]);
    }

    /** The customer updated My Profile, so their unsigned contract was reissued with the new details. */
    public function contractReissued(Project $project, Contract $contract): void
    {
        $this->toProjectManager($project, [
            'subject' => 'Contract updated',
            'kicker' => 'For your information · Contract',
            'heading' => '%s updated their details',
            'intro' => 'the customer corrected their name, contact number or address in My Profile, so a new contract version was issued for %s.',
            'rows' => [['Contract', $contract->code().' · version '.$contract->version_number]],
            'button' => 'Open the contract',
        ]);
    }

    /* ------------------------------------------------------------------ */
    /*  Billing                                                            */
    /* ------------------------------------------------------------------ */

    public function paymentSent(Billing $billing, Payment $payment): void
    {
        $project = $billing->project;

        $this->toProjectManager($project, [
            'subject' => 'Payment sent',
            'kicker' => 'Action needed · Payment',
            'heading' => '%s sent a payment',
            'intro' => 'a payment for %s is waiting for you to verify it against the receipt.',
            'rows' => [
                ['Bill', $this->billings->title($billing)],
                ['Amount', $this->peso((float) $payment->amount_paid)],
                ['Paid with', 'QR Ph · ref '.$payment->payment_reference],
                ['Date paid', $payment->payment_date->format('M j, Y')],
            ],
            'button' => 'Review the payment',
        ]);
    }

    public function billDisputed(Billing $billing, string $details, bool $withProof): void
    {
        $this->toProjectManager($billing->project, [
            'subject' => 'Bill disputed',
            'kicker' => 'Action needed · Billing',
            'heading' => '%s disputed a bill',
            'intro' => 'the customer of %s disputed a bill. It is on hold until you review it.',
            'rows' => [
                ['Bill', $this->billings->title($billing)],
                ['Amount', $this->peso((float) $billing->amount)],
                ['Proof attached', $withProof ? 'Yes' : 'No'],
            ],
            'quote' => $details,
            'quoteLabel' => 'Their reason',
            'button' => 'Review the dispute',
        ]);
    }

    /* ------------------------------------------------------------------ */
    /*  Bookkeeper                                                         */
    /* ------------------------------------------------------------------ */

    /** A payment was verified (QR Ph) or recorded in person (cash or cheque). */
    public function paymentReceived(Billing $billing, Payment $payment): void
    {
        $project = $billing->project;
        $inPerson = in_array($payment->payment_method, [Payment::METHOD_CASH, Payment::METHOD_CHEQUE], true);
        $method = match ($payment->payment_method) {
            Payment::METHOD_CASH => 'Cash',
            Payment::METHOD_CHEQUE => 'Cheque'.($payment->payment_reference ? ' No. '.$payment->payment_reference : ''),
            default => 'QR Ph · ref '.$payment->payment_reference,
        };

        $this->toBookkeepers($project, [
            'subject' => $inPerson ? 'Payment recorded' : 'Payment verified',
            'kicker' => 'For your records · Payment',
            'heading' => 'A payment was received',
            'intro' => 'a payment for %s was '.($inPerson ? 'recorded by the Project Manager.' : 'verified by the Project Manager.'),
            'rows' => [
                ['Bill', $this->billings->title($billing)],
                ['Amount', $this->peso((float) $payment->amount_paid)],
                ['Paid with', $method],
                ['Date paid', $payment->payment_date->format('M j, Y')],
            ],
            'button' => 'Open the project',
        ]);
    }

    /**
     * The project was completed or cancelled. A cancelled project is sent only when money
     * or costs were already recorded for it; otherwise there is nothing to close in the books.
     */
    public function projectClosed(Project $project, bool $completed, ?string $remarks = null): void
    {
        if (! $completed && ! $this->hasRecords($project)) {
            return;
        }

        $this->toBookkeepers($project, [
            'subject' => $completed ? 'Project completed' : 'Project cancelled',
            'kicker' => 'For your records · Project',
            'heading' => $completed ? 'A project was completed' : 'A project was cancelled',
            'intro' => $completed
                ? '%s is completed. Its costs can now be closed off.'
                : '%s was cancelled. No more expenses should be recorded for it.',
            'rows' => [],
            'quote' => $remarks,
            'quoteLabel' => $remarks ? 'Remarks' : null,
            'button' => 'Open the project',
        ]);
    }

    /** True when a verified payment or an active expense exists for the project. */
    private function hasRecords(Project $project): bool
    {
        return Payment::query()->where('status', Payment::STATUS_VERIFIED)
            ->whereHas('billing', fn ($q) => $q->where('project_id', $project->project_id))
            ->exists()
            || $project->expenses()->whereNull('archived_at')->exists();
    }

    /* ------------------------------------------------------------------ */
    /*  Recipients and sending                                             */
    /* ------------------------------------------------------------------ */

    /**
     * $m: subject, kicker, heading and intro (each with %s for the customer's first
     * name / the project title), rows, button, and optional quote and quoteLabel.
     */
    private function toProjectManager(Project $project, array $m): void
    {
        $project->loadMissing('projectManager.user');
        $this->toEmployee($project, $project->projectManager, $m, "/project-manager/projects/{$project->project_id}", "You got this because you're the Project Manager of this project.");
    }

    private function toDesignSpecialist(Project $project, array $m): void
    {
        $project->loadMissing('designSpecialist.user');
        $this->toEmployee($project, $project->designSpecialist, $m, "/design-specialist/projects/{$project->project_id}", "You got this because you're the Design Specialist of this project.");
    }

    private function toEmployee(Project $project, ?Employee $employee, array $m, string $path, string $why): void
    {
        if ($employee === null) {
            return;
        }

        $project->loadMissing('serviceRequest.customer', 'serviceRequest.eventType');
        $r = $project->serviceRequest;
        $title = ProjectController::titleOf($r);
        $code = ProjectController::projectCode($project);

        $this->send(collect([$employee->user]), fn (string $name) => new CustomerActionMail(
            subjectLine: "{$m['subject']} · {$title}",
            kicker: $m['kicker'],
            heading: sprintf($m['heading'], $this->customerName($r)),
            intro: sprintf($m['intro'], "{$title} ({$code})"),
            rows: $m['rows'],
            quote: $m['quote'] ?? null,
            quoteLabel: $m['quoteLabel'] ?? null,
            button: $m['button'],
            url: url($path),
            recipientName: $name,
            why: $why,
        ));
    }

    /** Every active Bookkeeper, opening the project's folder on their side. */
    private function toBookkeepers(Project $project, array $m): void
    {
        $project->loadMissing('serviceRequest.customer', 'serviceRequest.eventType');
        $r = $project->serviceRequest;
        $title = ProjectController::titleOf($r);
        $code = ProjectController::projectCode($project);
        $bookkeepers = User::query()
            ->whereHas('userRole', fn ($q) => $q->where('name', Role::Bookkeeper->value))
            ->get();

        $this->send($bookkeepers, fn (string $name) => new CustomerActionMail(
            subjectLine: "{$m['subject']} · {$title}",
            kicker: $m['kicker'],
            heading: $m['heading'],
            intro: sprintf($m['intro'], "{$title} ({$code})"),
            rows: $m['rows'],
            quote: $m['quote'] ?? null,
            quoteLabel: $m['quoteLabel'] ?? null,
            button: $m['button'],
            url: url("/bookkeeper/projects/{$project->project_id}"),
            recipientName: $name,
            why: "You got this because you're a Bookkeeper.",
        ));
    }

    /** Active Project Manager accounts. @return Collection<int, User> */
    private function allProjectManagers(): Collection
    {
        return User::query()
            ->whereHas('userRole', fn ($q) => $q->where('name', Role::ProjectManager->value))
            ->get()
            ->filter(fn (User $u) => $u->isActive())
            ->values();
    }

    /**
     * Queues one email per person (each says "Hi {name}"), to their employee email or,
     * when that is blank, their login email. Never throws.
     *
     * @param  Collection<int, User|null>  $users
     * @param  callable(string): CustomerActionMail  $mail
     */
    private function send(Collection $users, callable $mail): void
    {
        $sent = [];
        $inApp = app(InAppNotifications::class);

        foreach ($users->filter() as $user) {
            $employee = Employee::query()->where('user_id', $user->id)->first();

            if (! $user->isActive() || $employee?->employee_status === Employee::STATUS_INACTIVE) {
                continue;
            }

            $email = trim((string) ($employee?->email ?: $user->email));
            $name = $employee?->first_name ?: (strtok((string) $user->name, ' ') ?: 'there');

            // The same notice in the app, whether or not the email goes out.
            $inApp->fromMail($user, $mail($name));

            // One email per inbox, even if two accounts share it.
            if ($email === '' || isset($sent[mb_strtolower($email)])) {
                continue;
            }

            $sent[mb_strtolower($email)] = true;

            try {
                Mail::to($email)->queue($mail($name));
            } catch (Throwable $e) {
                report($e);
                $inApp->emailFailed((string) $mail($name)->subjectLine, $email);
            }
        }
    }

    /* ------------------------------------------------------------------ */
    /*  Formatting                                                         */
    /* ------------------------------------------------------------------ */

    private function customerName(ServiceRequest $r): string
    {
        return trim((string) $r->customer?->first_name) ?: 'A customer';
    }

    /** @return list<array{0: string, 1: string}> */
    private function meetingRows(ProjectSchedule $s, string $dateLabel = 'Date'): array
    {
        $online = $s->meeting_mode === ProjectSchedule::MODE_ONLINE;

        return array_values(array_filter([
            [$dateLabel, $this->when($s)],
            ['Meeting', $online ? 'Online' : 'Face to face'],
            ! $online && $s->meeting_place ? ['Place', $s->meeting_place] : null,
        ]));
    }

    /** "Mon, Nov 23, 2026 · 10:00 AM – 11:00 AM" (schedules are saved in Manila time). */
    private function when(ProjectSchedule $s): string
    {
        return $s->start_datetime->format('D, M j, Y').' · '.$this->time($s);
    }

    private function time(ProjectSchedule $s): string
    {
        return $s->start_datetime->format('g:i A').' – '.$s->end_datetime->format('g:i A');
    }

    private function budget(ServiceRequest $r): string
    {
        $min = (float) $r->budget_min;
        $max = $r->budget_max === null ? null : (float) $r->budget_max;

        return match (true) {
            $max === null => $this->peso($min).' and up',
            $max === $min => $this->peso($min),
            default => $this->peso($min).' – '.$this->peso($max),
        };
    }

    private function lower(string $label): string
    {
        return mb_strtolower($label);
    }

    private function peso(float $amount): string
    {
        return '₱'.number_format($amount, fmod($amount, 1.0) === 0.0 ? 0 : 2);
    }
}

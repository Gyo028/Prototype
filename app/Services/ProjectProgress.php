<?php

namespace App\Services;

use App\Models\Billing;
use App\Models\Contract;
use App\Models\DesignProposal;
use App\Models\Payment;
use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;
use App\Models\SiteAccessDocument;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The customer's 7-step timeline for a project, worked out from its status
 * and schedules. The page only shows what this returns.
 *
 *   Planning:  1 Consultation · 2 Ocular Visit · 3 Design · 4 Contract
 *   Execution: 5 Fabrication · 6 Installation
 *   Closed:    7 Completed
 *
 * The reservation fee is a bill (Billing & Payments), not a step: after the
 * consultation the project moves to the Ocular Visit step (or Design, when no
 * visit is needed), which asks the customer to pay it first.
 *
 * Step states:
 *  - done       finished; can be opened (read-only)
 *  - current    where the project is now
 *  - locked     not reached yet; can't be opened
 *  - skipped    not needed (an ocular visit the consultation said wasn't required)
 *  - cancelled  where a cancelled project stopped
 *
 * "On Hold" is not a step state: the current step shows it in its next action.
 */
class ProjectProgress
{
    public const STEPS = [
        'consultation' => ['Consultation', 'planning', 'Meet our team to talk through your request.'],
        'ocular_visit' => ['Ocular Visit', 'planning', 'Our team visits your venue to take measurements and check the site.'],
        // The step is "Proposal" for the customer; the project status during it stays "Designing".
        'design' => ['Proposal', 'planning', 'Our team prepares your design proposal and final quotation for your approval.'],
        'contract' => ['Contract', 'planning', 'Review and sign your project contract.'],
        'fabrication' => ['Fabrication', 'execution', 'We build and prepare the pieces for your event.'],
        'installation' => ['Installation', 'execution', 'We set up at your venue, ready for your event.'],
        'completed' => ['Completed', 'closed', 'Your event is done. Thank you for choosing us!'],
    ];

    public const DONE = 'done';

    public const CURRENT = 'current';

    public const LOCKED = 'locked';

    public const SKIPPED = 'skipped';

    public const CANCELLED = 'cancelled';

    /**
     * Loads what for() reads, for many projects at once: one query per relation for
     * the whole list, not per project. The reservation fee and final bill are picked
     * out of the project's bills (same rule as Project::reservationFee() and
     * finalBill()) instead of being queried again.
     *
     * @param  EloquentCollection<int, Project>  $projects
     */
    public function preload(EloquentCollection $projects): void
    {
        $projects->loadMissing(['status', 'serviceRequest', 'schedules.outcome', 'billings.payments', 'siteAccessDocuments', 'designProposals', 'contracts']);

        foreach ($projects as $project) {
            $bills = $project->billings->sortBy('billing_id');
            $project->setRelation('reservationFee', $bills->where('billing_type', Billing::TYPE_RESERVATION_FEE)->last());
            $project->setRelation('finalBill', $bills->where('billing_type', Billing::TYPE_FINAL_BILLING)->first());
        }
    }

    /**
     * @return array{
     *     steps: list<array{key: string, label: string, phase: string, description: string, state: string, note: string|null, summary: string|null, details: list<array{label: string, value: string}>}>,
     *     currentStep: string,
     *     nextAction: array{title: string, detail: string, actionNeeded: bool, button: string|null, billId: int|null},
     *     stepAction: array{title: string, detail: string, actionNeeded: bool, button: string|null, billId: int|null}
     * }
     *
     * nextAction.button: the label of the button that does the action ("Pay now",
     * "Review design"…) when the customer has something to do; billId: the bill,
     * for a payment. The dashboard's "Needs action" list uses both.
     *
     * stepAction: the same, minus the final bill (its own bar in the project page
     * header): what the project page's band says. On every other step it equals
     * nextAction; on Fabrication and Installation it says what the work is at, while
     * nextAction asks to pay the final bill until it is paid.
     */
    public function for(Project $project): array
    {
        $project->loadMissing(['status', 'serviceRequest', 'schedules.outcome', 'reservationFee.payments', 'siteAccessDocuments', 'designProposals', 'contracts', 'finalBill.payments']);
        $schedules = $project->schedules;
        $keys = array_keys(self::STEPS);

        $statusName = $project->status->status_name;
        $cancelled = $statusName === ProjectStatus::CANCELLED;
        $completed = $statusName === ProjectStatus::COMPLETED;
        $current = $this->currentIndex($project, $schedules);
        $ocularSkipped = $project->ocular_visit_required === false;
        $ocularIndex = array_search('ocular_visit', $keys, true);

        $steps = [];

        foreach ($keys as $i => $key) {
            [$label, $phase, $description] = self::STEPS[$key];
            // A delivery-only custom project: the installation step is the delivery.
            if ($key === 'installation' && $project->isDeliveryOnly()) {
                [$label, $description] = ['Delivery', 'We deliver your items to you.'];
            }

            $state = match (true) {
                $cancelled && $i === $current => self::CANCELLED,
                $i === $ocularIndex && $ocularSkipped && $i < $current => self::SKIPPED,
                $i < $current, $completed => self::DONE,
                $i === $current => self::CURRENT,
                default => self::LOCKED,
            };

            $note = $this->note($key, $state, $project, $schedules);

            $steps[] = [
                'key' => $key,
                'label' => $label,
                'phase' => $phase,
                'description' => $description,
                'state' => $state,
                // Short line under the step in the timeline.
                'note' => $note,
                // One line on the folded card.
                'summary' => $this->summary($key, $state, $note, $project),
                // Label/value rows on the open card (Consultation has its own panel).
                'details' => $state === self::LOCKED ? [] : $this->details($key, $state, $project, $schedules),
            ];
        }

        return [
            'steps' => $steps,
            'currentStep' => $keys[$current],
            'nextAction' => $this->nextAction($keys[$current], $project, $schedules),
            'stepAction' => $this->nextAction($keys[$current], $project, $schedules, finalBill: false),
        ];
    }

    /** Which step the project is on (0–6). */
    private function currentIndex(Project $project, Collection $schedules): int
    {
        $held = $this->latest($schedules, ProjectSchedule::TYPE_CONSULTATION, ProjectSchedule::STATUS_COMPLETED);
        // After the consultation: the ocular visit, or design when no visit is needed.
        $afterConsultation = $project->ocular_visit_required === false ? 2 : 1;

        return match ($project->status->status_name) {
            // A "proceed" decision moves the customer on; the reservation fee is paid there.
            ProjectStatus::CONSULTATION => $held && $project->customer_proceed_decision === Project::DECISION_PROCEED ? $afterConsultation : 0,
            ProjectStatus::BOOKED => $afterConsultation,
            ProjectStatus::SITE_ASSESSMENT => 1,
            ProjectStatus::DESIGNING => 2,
            ProjectStatus::CONTRACT => 3,
            ProjectStatus::FABRICATING => 4,
            ProjectStatus::INSTALLING => 5,
            ProjectStatus::COMPLETED => 6,
            // Cancelled: where the unpaid reservation fee stopped it, at the design step if a
            // designer was already assigned, otherwise at the consultation.
            default => match (true) {
                $project->reservationFee?->status === Billing::STATUS_OVERDUE => $afterConsultation,
                $project->design_specialist_id !== null => 2,
                default => 0,
            },
        };
    }

    /**
     * True while the reservation fee is the next thing to do: the customer chose
     * to proceed after the consultation, and the fee isn't verified yet.
     */
    public function feeOutstanding(Project $project): bool
    {
        $project->loadMissing(['status', 'schedules']);

        return $project->status->status_name === ProjectStatus::CONSULTATION
            && $project->customer_proceed_decision === Project::DECISION_PROCEED
            && $this->latest($project->schedules, ProjectSchedule::TYPE_CONSULTATION, ProjectSchedule::STATUS_COMPLETED) !== null;
    }

    /** The short line under a step in the timeline. */
    private function note(string $key, string $state, Project $project, Collection $schedules): ?string
    {
        if ($state === self::LOCKED) {
            return null;
        }

        if ($state === self::SKIPPED) {
            return 'Not needed';
        }

        if ($state === self::CANCELLED) {
            return 'Cancelled';
        }

        $done = $state === self::DONE;

        return match ($key) {
            'consultation' => ($s = $this->latest($schedules, ProjectSchedule::TYPE_CONSULTATION, ProjectSchedule::STATUS_COMPLETED))
                ? 'Held '.$this->day($s->start_datetime)
                : (($s = $this->active($schedules, ProjectSchedule::TYPE_CONSULTATION)) ? 'Booked for '.$this->day($s->start_datetime) : null),
            'ocular_visit' => $this->feeOutstanding($project) ? $this->feeNote($project) : (($s = $this->latest($schedules, ProjectSchedule::TYPE_OCULAR_VISIT, ProjectSchedule::STATUS_COMPLETED))
                ? 'Visited '.$this->day($s->start_datetime)
                : (($s = $this->active($schedules, ProjectSchedule::TYPE_OCULAR_VISIT)) ? 'Booked for '.$this->day($s->start_datetime) : null)),
            'design' => $this->feeOutstanding($project) ? $this->feeNote($project) : $this->designNote($project, $done),
            'contract' => $this->contractNote($project, $done),
            'fabrication', 'installation' => ($s = $this->work($schedules, $key))
                ? ($s->schedule_status === ProjectSchedule::STATUS_COMPLETED
                    ? 'Done '.$this->day($s->completed_at ?? $s->end_datetime)
                    : $this->range($s))
                : ($state === self::CURRENT ? 'Dates to follow' : null),
            'completed' => ($event = $this->latest($schedules, ProjectSchedule::TYPE_EVENT)) ? 'Event on '.$this->day($event->start_datetime) : null,
            default => null,
        };
    }

    /** The version the customer approved, if any. */
    private function approvedProposal(Project $project): ?DesignProposal
    {
        return $project->designProposals->firstWhere('customer_decision', DesignProposal::APPROVED);
    }

    /** Timeline note for the design step: approved version, ready for review, or revision requested. */
    private function designNote(Project $project, bool $done): ?string
    {
        if ($approved = $this->approvedProposal($project)) {
            return 'Approved v'.$approved->version_number;
        }

        if ($done) {
            return 'Approved';
        }

        $latest = $project->designProposals->filter->isVisibleToCustomer()->sortBy('version_number')->last();

        return match ($latest?->customer_decision) {
            DesignProposal::PENDING => 'Ready for review · v'.$latest->version_number,
            DesignProposal::REVISION_REQUESTED => 'Revision requested',
            default => null,
        };
    }

    /** The newest contract version, if any. */
    private function latestContract(Project $project): ?Contract
    {
        return $project->contracts->sortBy('version_number')->last();
    }

    /** Timeline note for the contract: ready to sign, sent, verified. */
    private function contractNote(Project $project, bool $done): ?string
    {
        $contract = $this->latestContract($project);

        if ($done) {
            return $contract?->status === Contract::STATUS_VERIFIED && $contract->verified_at
                ? 'Verified '.$this->day($contract->verified_at)
                : 'Signed';
        }

        if ($contract === null) {
            return null;
        }

        if ($contract->status === Contract::STATUS_VERIFIED) {
            return 'Verified';
        }

        return match ($contract->status) {
            Contract::STATUS_SIGNED => 'Signed · in review',
            default => $contract->version_number > 1 ? 'Sign again · v'.$contract->version_number : 'Ready to sign',
        };
    }

    /** Timeline note while the reservation fee is outstanding: due, sent or disputed. */
    private function feeNote(Project $project): ?string
    {
        $bill = $project->reservationFee;

        if ($bill === null) {
            return 'Fee being prepared';
        }

        return match (true) {
            $bill->hasOpenDispute() => 'Fee disputed',
            $bill->payments->contains('status', Payment::STATUS_SUBMITTED) => 'Fee payment sent',
            default => 'Fee due '.$this->day($bill->due_date),
        };
    }

    /** The folded card's line: the note, plus the decision for the consultation. */
    private function summary(string $key, string $state, ?string $note, Project $project): ?string
    {
        if ($state === self::LOCKED) {
            return null;
        }

        if ($key === 'consultation' && $project->customer_proceed_decision !== null) {
            $decision = [
                Project::DECISION_PROCEED => 'You decided to proceed',
                Project::DECISION_HOLD => 'On hold',
                Project::DECISION_CANCELLED => 'You decided not to proceed',
            ][$project->customer_proceed_decision];

            return $note ? "{$note} · {$decision}" : $decision;
        }

        return $note;
    }

    /**
     * What happened in a step, as label/value rows. Steps that are not built
     * yet (payments, design proposals, contracts) only show their status.
     *
     * @return list<array{label: string, value: string}>
     */
    private function details(string $key, string $state, Project $project, Collection $schedules): array
    {
        $row = fn (string $label, string $value) => ['label' => $label, 'value' => $value];
        $done = $state === self::DONE;

        switch ($key) {
            case 'ocular_visit':
                if ($state === self::SKIPPED) {
                    return [$row('Status', 'Not needed: the consultation found that no site visit was required.')];
                }

                $visit = $this->latest($schedules, ProjectSchedule::TYPE_OCULAR_VISIT, ProjectSchedule::STATUS_COMPLETED)
                    ?? $this->active($schedules, ProjectSchedule::TYPE_OCULAR_VISIT);

                if ($visit === null) {
                    return [];
                }

                $rows = $this->scheduleRows($visit, match ($visit->schedule_status) {
                    ProjectSchedule::STATUS_COMPLETED => 'Visited',
                    ProjectSchedule::STATUS_PENDING => 'Pending document review',
                    default => 'Booked',
                });

                if ($visit->outcome) {
                    $rows[] = $row('Site assessment', 'Recorded '.$this->day($visit->outcome->recorded_at, true));
                }

                return $rows;

            case 'design':
                $approved = $this->approvedProposal($project);

                if ($approved) {
                    return [
                        $row('Version', 'Version '.$approved->version_number),
                        $row('Quotation', $this->peso((float) $approved->quotation_amount)),
                        $row('Approved on', $approved->decision_date ? $this->day($approved->decision_date, true) : '—'),
                    ];
                }

                return $done ? [$row('Status', 'Design proposal and quotation approved')] : [];

            case 'contract':
                $contract = $project->contracts->firstWhere('status', Contract::STATUS_VERIFIED);

                if ($contract === null) {
                    return $done ? [$row('Status', 'Contract signed and verified')] : [];
                }

                $final = $project->finalBill;
                $paid = $final?->payments->firstWhere('status', Payment::STATUS_VERIFIED);

                return array_values(array_filter([
                    $row('Contract', $contract->code().' · version '.$contract->version_number),
                    $contract->signed_at ? $row('Signed on', $this->day($contract->signed_at, true).($contract->sign_method === Contract::METHOD_ELECTRONIC ? ' · e-signed' : ' · signed copy uploaded')) : null,
                    $contract->verified_at ? $row('Verified on', $this->day($contract->verified_at, true)) : null,
                    $final ? $row('Final bill', $this->peso((float) $final->amount).($paid ? ' · paid '.$this->day($paid->payment_date, true) : ' · pay by '.$this->day($final->due_date, true))) : null,
                ]));

            case 'fabrication':
            case 'installation':
                $work = $this->work($schedules, $key);

                if ($work === null) {
                    return [];
                }

                $doneOn = $work->schedule_status === ProjectSchedule::STATUS_COMPLETED;

                return array_values(array_filter([
                    $row('Dates', $this->range($work, true)),
                    $row('Status', $doneOn
                        ? 'Done on '.$this->day($work->completed_at ?? $work->end_datetime, true)
                        : ($work->start_datetime->toDateString() <= Carbon::now(ConsultationScheduler::TIMEZONE)->toDateString() ? 'In progress' : 'Scheduled')),
                ]));

            case 'completed':
                $event = $this->latest($schedules, ProjectSchedule::TYPE_EVENT);

                return $event ? [$row('Event', $this->day($event->start_datetime, true))] : [];

            default:
                return [];
        }
    }

    /** @return list<array{label: string, value: string}> */
    private function scheduleRows(ProjectSchedule $s, string $status): array
    {
        return [
            ['label' => 'Date', 'value' => $this->day($s->start_datetime, true)],
            ['label' => 'Time', 'value' => $s->start_datetime->format('g:i A').' – '.$s->end_datetime->format('g:i A')],
            ['label' => 'Status', 'value' => $status],
        ];
    }

    /** @return array{title: string, detail: string, actionNeeded: bool, button: string|null, billId: int|null} */
    private function nextAction(string $step, Project $project, Collection $schedules, bool $finalBill = true): array
    {
        $action = fn (string $title, string $detail, bool $needed = false, ?string $button = null, ?int $billId = null) => ['title' => $title, 'detail' => $detail, 'actionNeeded' => $needed, 'button' => $button, 'billId' => $billId];

        if ($project->status->status_name === ProjectStatus::CANCELLED) {
            $bill = $project->reservationFee;
            // Why the consultation step stopped it (ConsultationDeadlines), kept on the event's schedule.
            $remark = $schedules->firstWhere('schedule_type', ProjectSchedule::TYPE_EVENT)?->remarks;

            return $action(
                'This project was cancelled',
                match (true) {
                    $bill?->status === Billing::STATUS_OVERDUE => 'The reservation fee was not paid by '.$this->day($bill->due_date, true).'. Contact us if you would like to start a new request.',
                    $remark === ConsultationDeadlines::UNBOOKED_REMARK => 'No consultation was booked within a week of approval. Send a new request if you would still like us to style your event.',
                    $remark === ConsultationDeadlines::NO_SHOW_REMARK => 'You were not able to attend your consultation. Send a new request if you would still like us to style your event.',
                    $remark === OcularVisitDeadlines::UNBOOKED_REMARK => 'No ocular visit was booked within 2 weeks of your reservation fee. As stated in our agreement, the fee is not refundable.',
                    $remark === OcularVisitDeadlines::NO_SHOW_REMARK => 'No one was at the venue for your ocular visit. As stated in our agreement, the reservation fee is not refundable.',
                    default => 'Contact us if you would like to start a new request.',
                },
            );
        }

        if ($project->isOnHold()) {
            return $action('Your project is on hold', 'Let our team know when you are ready to continue.');
        }

        switch ($step) {
            case 'consultation':
                if ($s = $this->active($schedules, ProjectSchedule::TYPE_CONSULTATION)) {
                    $mode = match (true) {
                        $s->meeting_mode === ProjectSchedule::MODE_ONLINE => 'online',
                        $s->meeting_place !== null => "face to face at {$s->meeting_place}",
                        default => 'face to face',
                    };

                    return $action('Attend your consultation', $this->day($s->start_datetime, true).' at '.$s->start_datetime->format('g:i A').", {$mode}.");
                }

                if ($this->latest($schedules, ProjectSchedule::TYPE_CONSULTATION, ProjectSchedule::STATUS_COMPLETED)) {
                    return $action('Waiting for your consultation outcome', 'Our team is recording the results of your consultation.');
                }

                $bookBy = app(ConsultationScheduler::class)->latestDate($project);

                return $action(
                    'Book your consultation',
                    'Pick a date and time to meet our team by '.$bookBy->format('D, M j').', or this project will be cancelled.',
                    true,
                    'Book now',
                );

            case 'ocular_visit':
                if ($this->feeOutstanding($project)) {
                    return $this->feeAction($project, 'You can book your ocular visit once it is verified.');
                }

                if ($project->ocular_visit_required !== true) {
                    return $action('Waiting for our team', 'We are confirming whether a site visit is needed for your venue.');
                }

                if ($s = $this->active($schedules, ProjectSchedule::TYPE_OCULAR_VISIT)) {
                    // A document our team asked for, or the visit still waiting for our team to confirm it.
                    if ($s->schedule_status === ProjectSchedule::STATUS_PENDING || app(SiteAccessDocuments::class)->awaitsCustomer($project)) {
                        return $this->documentsAction($project, $s);
                    }

                    return $action(
                        'Attend your ocular visit',
                        $this->day($s->start_datetime, true).', '.$s->start_datetime->format('g:i A').' – '.$s->end_datetime->format('g:i A').', at '.$project->serviceRequest->venue.'.',
                    );
                }

                if ($held = $this->latest($schedules, ProjectSchedule::TYPE_OCULAR_VISIT, ProjectSchedule::STATUS_COMPLETED)) {
                    return $held->outcome
                        ? $action('Your site assessment is ready', 'See the report and venue photos below. Our team starts on your design next.')
                        : $action('Waiting for the site assessment', 'Our team is writing up what they found at your venue.');
                }

                $bookBy = app(OcularVisitScheduler::class)->latestDate($project);

                return $action(
                    'Book your ocular visit',
                    'Pick a date and time for our team to visit your venue by '.$bookBy->format('D, M j').', or this project will be cancelled.',
                    true,
                    'Book now',
                );

            case 'design':
                if ($this->feeOutstanding($project)) {
                    return $this->feeAction($project, 'Our team starts on your design once it is verified.');
                }

                $latest = $project->designProposals->filter->isVisibleToCustomer()->sortBy('version_number')->last();

                if ($latest?->customer_decision === DesignProposal::PENDING) {
                    return $action(
                        'Review your design proposal',
                        'Version '.$latest->version_number.' is ready, with a quotation of '.$this->peso((float) $latest->quotation_amount).'. Approve it or ask for changes.',
                        true,
                        'Review design',
                    );
                }

                if ($latest?->customer_decision === DesignProposal::REVISION_REQUESTED) {
                    return $action('Revision in progress', 'Our team is updating your design based on your comments.');
                }

                return $action(
                    'Waiting for your design proposal',
                    $project->design_specialist_id ? 'Our team is working on it.' : 'Our team will start on your design soon.',
                );

            case 'contract':
                return $this->contractAction($project, $finalBill);

            case 'fabrication':
                $work = $this->work($schedules, ProjectSchedule::TYPE_FABRICATION);

                if ($finalBill && ($pay = $this->finalBillAction($project))) {
                    return $pay;
                }

                return $work
                    ? $action('Nothing needed from you', "We're making the pieces for your event: ".$this->range($work, true).'. You will see photos here once it is done.')
                    : $action('Nothing needed from you', 'Our team will set the fabrication dates soon.');

            case 'installation':
                $work = $this->work($schedules, ProjectSchedule::TYPE_INSTALLATION);
                $event = $this->latest($schedules, ProjectSchedule::TYPE_EVENT);

                if ($finalBill && ($pay = $this->finalBillAction($project))) {
                    return $pay;
                }

                if ($project->isDeliveryOnly()) {
                    return $work
                        ? $action('Nothing needed from you', 'We deliver your items on '.$this->range($work, true).'.')
                        : $action('Nothing needed from you', 'Our team will set the delivery date soon.');
                }

                return $work
                    ? $action('Nothing needed from you', "We're setting up at your venue: ".$this->range($work, true).'.'.($event ? ' Your event: '.$this->day($event->start_datetime, true).'.' : ''))
                    : $action('Nothing needed from you', 'Our team will set the installation dates soon.');

            default:
                return $action('Your project is complete', 'Thank you! Ratings and reviews will open here soon.');
        }
    }

    /**
     * The reservation fee, on the step after the consultation. $next says what
     * paying it unlocks.
     *
     * @return array{title: string, detail: string, actionNeeded: bool, button: string|null, billId: int|null}
     */
    private function feeAction(Project $project, string $next): array
    {
        $action = fn (string $title, string $detail, bool $needed = false, ?string $button = null, ?int $billId = null) => ['title' => $title, 'detail' => $detail, 'actionNeeded' => $needed, 'button' => $button, 'billId' => $billId];
        $bill = $project->reservationFee;

        if ($bill === null) {
            return $action(
                'Your reservation fee bill is being prepared',
                $this->peso($project->serviceRequest->reservationFee()).' (10% of '.$project->serviceRequest->reservationFeeBasis().'). You will be able to pay it on Billing & Payments.',
            );
        }

        $latest = $bill->payments->sortByDesc('payment_id')->first();
        $due = $this->day($bill->due_date, true);

        return match (true) {
            $bill->hasOpenDispute() => $action('Your reservation fee is disputed', 'Our team is reviewing your dispute. The bill is on hold until then.'),
            $latest?->status === Payment::STATUS_SUBMITTED => $action('Waiting for payment verification', "We received your reservation fee payment. {$next}"),
            $latest?->status === Payment::STATUS_REJECTED => $action(
                'Your payment was not accepted',
                ($latest->remarks ? 'Reason: '.rtrim($latest->remarks, '. ').'. ' : '')."Please pay your reservation fee again by {$due}.",
                true,
                'Pay now',
                $bill->billing_id,
            ),
            default => $action('Pay your reservation fee', $this->peso((float) $bill->amount)." by QR Ph, due {$due}. {$next}", true, 'Pay now', $bill->billing_id),
        };
    }

    /**
     * The contract step: sign, then wait for verification (the project then moves to Fabrication).
     *
     * @return array{title: string, detail: string, actionNeeded: bool, button: string|null, billId: int|null}
     */
    private function contractAction(Project $project, bool $finalBill = true): array
    {
        $action = fn (string $title, string $detail, bool $needed = false, ?string $button = null, ?int $billId = null) => ['title' => $title, 'detail' => $detail, 'actionNeeded' => $needed, 'button' => $button, 'billId' => $billId];
        $contract = $this->latestContract($project);

        if ($contract === null) {
            return $action('Waiting for your contract', 'Your contract is being prepared.');
        }

        if ($contract->status === Contract::STATUS_ISSUED) {
            $previous = $project->contracts->firstWhere('version_number', $contract->version_number - 1);

            if ($contract->correction_requested_at !== null) {
                return $action('Your correction request was sent', 'Our team is checking what you reported and will send a corrected contract.');
            }

            if ($previous?->status === Contract::STATUS_REJECTED) {
                return $action(
                    'Your signed contract was not accepted',
                    ($previous->rejection_reason ? 'Reason: '.rtrim($previous->rejection_reason, '. ').'. ' : '').'Please review and sign the contract again.',
                    true,
                    'Sign contract',
                );
            }

            if ($previous?->status === Contract::STATUS_REPLACED) {
                return $action('Your contract was corrected', 'Please review the corrected details, then sign it.', true, 'Sign contract');
            }

            return $action('Review and sign your contract', 'Read the contract, then sign it here or upload a signed copy.', true, 'Sign contract');
        }

        if ($contract->status === Contract::STATUS_SIGNED) {
            return $action('Waiting for contract verification', 'Our team is checking your signed contract.');
        }

        // Verified: the project moves on to Fabrication; the final bill is asked for there.
        return ($finalBill ? $this->finalBillAction($project) : null) ?? $action('Your contract is verified', 'We will start making the pieces for your event.');
    }

    /**
     * The final bill while it isn't paid yet (Fabrication and Installation): pay it
     * by the event day. Null once it is paid, or before it exists.
     *
     * @return array{title: string, detail: string, actionNeeded: bool, button: string|null, billId: int|null}|null
     */
    private function finalBillAction(Project $project): ?array
    {
        $action = fn (string $title, string $detail, bool $needed = false, ?string $button = null, ?int $billId = null) => ['title' => $title, 'detail' => $detail, 'actionNeeded' => $needed, 'button' => $button, 'billId' => $billId];
        $bill = $project->finalBill;

        if ($bill === null || $bill->status === Billing::STATUS_PAID) {
            return null;
        }

        $latest = $bill->payments->sortByDesc('payment_id')->first();
        $by = $this->day($bill->due_date, true);

        return match (true) {
            $latest?->status === Payment::STATUS_VERIFIED => null,
            $latest?->status === Payment::STATUS_SUBMITTED => null, // the work message shows; the bill page says it is being checked
            $bill->hasOpenDispute() => $action('Your final bill is disputed', 'Our team is reviewing your dispute. The bill is on hold until then.'),
            $latest?->status === Payment::STATUS_REJECTED => $action(
                'Your payment was not accepted',
                ($latest->remarks ? 'Reason: '.rtrim($latest->remarks, '. ').'. ' : '').'Please pay your final bill again, any time before '.$by.'.',
                true,
                'Pay now',
                $bill->billing_id,
            ),
            default => $action(
                'Pay your final bill',
                $this->peso((float) $bill->amount).' by QR Ph, any time before '.$by.'. We are already working on your project; it can be completed once this is paid.',
                true,
                'Pay now',
                $bill->billing_id,
            ),
        };
    }

    /**
     * A booked ocular visit that needs something: a document our team asked for (missing, or
     * a file that was not accepted), or the booking waiting for our team to confirm it.
     */
    private function documentsAction(Project $project, ProjectSchedule $visit): array
    {
        $when = $this->day($visit->start_datetime, true).', '.$visit->start_datetime->format('g:i A');
        $asked = $project->siteAccessDocuments->whereNull('replaced_at')
            ->filter(fn (SiteAccessDocument $d) => $d->awaitsCustomer())
            ->map(fn (SiteAccessDocument $d) => strtolower(SiteAccessDocument::TYPES[$d->document_type] ?? 'document').($d->remarks ? " ({$d->remarks})" : ''))
            ->values()->all();

        if ($asked !== []) {
            return [
                'title' => 'Upload the documents our team asked for',
                'detail' => 'Please upload your '.implode('; ', $asked).'. Your visit on '.$when.' is confirmed once we have them.',
                'actionNeeded' => true,
                'button' => 'Upload documents',
                'billId' => null,
            ];
        }

        return [
            'title' => 'Waiting for our team to confirm your visit',
            'detail' => "Our team is checking your booking for {$when}. We'll email you once it is confirmed.",
            'actionNeeded' => false,
            'button' => null,
            'billId' => null,
        ];
    }

    /** The latest schedule of a type (optionally with a status). */
    /** The current (not moved) fabrication or installation schedule. */
    private function work(Collection $schedules, string $type): ?ProjectSchedule
    {
        return $schedules
            ->where('schedule_type', $type)
            ->where('schedule_status', '!=', ProjectSchedule::STATUS_CANCELLED)
            ->sortByDesc('schedule_id')
            ->first();
    }

    private function latest(Collection $schedules, string $type, ?string $status = null): ?ProjectSchedule
    {
        return $schedules
            ->where('schedule_type', $type)
            ->when($status !== null, fn ($c) => $c->where('schedule_status', $status))
            ->sortByDesc('start_datetime')
            ->first();
    }

    /** The booked (not yet held) schedule of a type. */
    private function active(Collection $schedules, string $type): ?ProjectSchedule
    {
        return $schedules
            ->where('schedule_type', $type)
            ->whereIn('schedule_status', ProjectSchedule::ACTIVE_STATUSES)
            ->sortByDesc('start_datetime')
            ->first();
    }

    /** "Nov 23" or, long, "Mon, Nov 23, 2026". */
    private function day(CarbonInterface $date, bool $long = false): string
    {
        return $date->format($long ? 'D, M j, Y' : 'M j');
    }

    /** "Dec 4" or "Dec 4 – Dec 6" (long: with weekday and year). */
    private function range(ProjectSchedule $s, bool $long = false): string
    {
        $start = $this->day($s->start_datetime, $long);
        $end = $this->day($s->end_datetime, $long);

        return $start === $end ? $start : "{$start} – {$end}";
    }

    private function peso(float $amount): string
    {
        return '₱'.number_format($amount, $amount == floor($amount) ? 0 : 2);
    }
}

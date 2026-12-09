<?php

namespace App\Services;

use App\Http\Controllers\Customer\ProjectController as CustomerProjectController;
use App\Http\Controllers\ProjectManager\ProjectController;
use App\Models\Billing;
use App\Models\Contract;
use App\Models\DesignProposal;
use App\Models\Payment;
use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;
use App\Models\ServiceRequest;
use App\Models\SiteAccessDocument;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The rows of the Project Manager's Projects and Service Requests tables.
 *
 * Each row carries only what the table shows. For projects, the server also works out the
 * next step and whether it is the Project Manager's turn ("Needs action"), from the
 * statuses already saved, so the page does not need every project's full details.
 *
 * Related records are eager-loaded with only the columns the rules read, and the
 * appointment outcomes and submitted payments are reduced to flags in the same queries.
 */
class ProjectManagerLists
{
    private CarbonInterface $now;

    public function __construct()
    {
        $this->now = Carbon::now(AppointmentScheduler::TIMEZONE);
    }

    /**
     * Every project, newest first.
     *
     * For the Owner ($forOwner), the same rows say who handles each project, and the line
     * under the title is neutral: it is the Owner's turn only when a design proposal waits
     * for their review. $only limits it to one project (the Owner's project page band).
     *
     * @return list<array<string, mixed>>
     */
    public function projects(bool $forOwner = false, ?int $only = null): array
    {
        return Project::query()
            ->when($only !== null, fn ($q) => $q->whereKey($only))
            ->select(['project_id', 'project_code', 'service_request_id', 'current_status_id', 'project_manager_id', 'design_specialist_id', 'design_deadline', 'customer_proceed_decision', 'ocular_visit_required', 'created_at'])
            ->with([
                'status:status_id,status_name',
                'serviceRequest:service_request_id,customer_id,event_type_id,request_type,project_title,start_date,end_date',
                'serviceRequest.customer:customer_id,first_name,middle_name,last_name',
                'serviceRequest.eventType:event_type_id,event_type_name',
                'schedules' => fn ($q) => $q
                    ->select(['schedule_id', 'project_id', 'schedule_type', 'schedule_status', 'start_datetime', 'end_datetime', 'meeting_mode', 'meeting_link', 'needs_reschedule'])
                    ->where('schedule_type', '!=', ProjectSchedule::TYPE_EVENT)
                    ->withExists('outcome'),
                'billings' => fn ($q) => $q
                    ->select(['billing_id', 'project_id', 'billing_type', 'amount', 'status', 'due_date', 'dispute_status'])
                    ->withExists([
                        'payments as has_submitted_payment' => fn ($p) => $p->where('status', Payment::STATUS_SUBMITTED),
                        'payments as has_verified_payment' => fn ($p) => $p->where('status', Payment::STATUS_VERIFIED),
                    ]),
                'siteAccessDocuments:document_id,project_id,status,replaced_at',
                'contracts:contract_id,project_id,version_number,status,correction_requested_at',
                'designProposals:design_proposal_id,project_id,version_number,status,pm_review_decision,owner_review_decision,customer_decision',
                'designSpecialist:employee_id,first_name,last_name',
                ...($forOwner ? ['projectManager:employee_id,first_name,last_name'] : []),
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('project_id')
            ->get()
            ->map(function (Project $p) use ($forOwner) {
                $r = $p->serviceRequest;
                $statusName = $p->status?->status_name;
                $next = $forOwner ? $this->ownerLine($p, $statusName) : $this->nextStep($p, $statusName);

                return [
                    'id' => $p->project_id,
                    'code' => (string) $p->project_code,
                    'title' => CustomerProjectController::titleOf($r),
                    'custom' => $r->isCustom(),
                    'customer' => $r->customer?->full_name ?? '—',
                    'startDate' => $r->start_date->toDateString(),
                    'endDate' => $r->end_date->toDateString(),
                    'status' => ProjectController::STATUS_NAMES[$statusName] ?? (string) $statusName,
                    'next' => $next['text'],
                    'attention' => $next['attention'],
                    // A completed project (the event is done) can still have bills to pay.
                    'unpaid' => $statusName === ProjectStatus::COMPLETED ? self::unpaid($p) : null,
                ] + ($forOwner ? [
                    'handledBy' => [
                        'projectManager' => $p->projectManager?->full_name,
                        'designer' => $p->designSpecialist?->full_name,
                    ],
                ] : []);
            })
            ->values()
            ->all();
    }

    /** What is still owed on the project's bills (issued or overdue, with no verified payment), or null when nothing is. */
    public static function unpaid(Project $p): ?float
    {
        $owed = $p->billings
            ->filter(fn ($b) => $b->status !== Billing::STATUS_PAID && ! $b->has_verified_payment)
            ->sum(fn ($b) => (float) $b->amount);

        return $owed > 0 ? round($owed, 2) : null;
    }

    /**
     * Every service request, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function requests(): array
    {
        return ServiceRequest::query()
            ->select(['service_request_id', 'request_code', 'customer_id', 'event_type_id', 'request_type', 'project_title', 'start_date', 'end_date', 'request_status', 'pm_remarks', 'reviewed_at', 'created_at'])
            ->with([
                'customer:customer_id,first_name,middle_name,last_name',
                'eventType:event_type_id,event_type_name',
                'project:project_id,service_request_id,project_code',
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('service_request_id')
            ->get()
            ->map(fn (ServiceRequest $r) => [
                'id' => $r->service_request_id,
                'code' => (string) $r->request_code,
                'title' => CustomerProjectController::titleOf($r),
                'custom' => $r->isCustom(),
                'customer' => $r->customer?->full_name ?? '—',
                'startDate' => $r->start_date->toDateString(),
                'endDate' => $r->end_date->toDateString(),
                'status' => ucfirst($r->request_status),
                'submittedAt' => $r->created_at?->toIso8601String(),
                'decidedAt' => $r->reviewed_at?->toIso8601String(),
                'remarks' => $r->pm_remarks,
                'projectCode' => $r->project?->project_code,
            ])
            ->values()
            ->all();
    }

    /**
     * The project's next step, and whether it is the Project Manager's turn.
     *
     * @return array{text: ?string, attention: bool}
     */
    /**
     * The Owner's line under the title: their turn when the newest proposal waits for them,
     * otherwise where the project stands, naming the Project Manager when it is their turn.
     *
     * @return array{text: string|null, attention: bool}
     */
    private function ownerLine(Project $p, ?string $statusName): array
    {
        $waiting = self::awaitingOwner($p, $statusName);
        if ($waiting !== null) {
            return ['text' => "Version {$waiting->version_number} waits for your review", 'attention' => true];
        }

        $next = $this->nextStep($p, $statusName);
        $text = $next['attention'] && $next['text'] ? 'Project Manager: '.lcfirst($next['text']) : $next['text'];

        return ['text' => $text, 'attention' => false];
    }

    /** The newest version when the Project Manager approved it and it waits for the Owner, or null. */
    public static function awaitingOwner(Project $p, ?string $statusName): ?DesignProposal
    {
        if ($statusName !== ProjectStatus::DESIGNING) {
            return null;
        }

        $latest = $p->designProposals->where('status', DesignProposal::STATUS_SUBMITTED)->sortByDesc('version_number')->first();

        return $latest?->pm_review_decision === DesignProposal::APPROVED && $latest->owner_review_decision === DesignProposal::PENDING ? $latest : null;
    }

    private function nextStep(Project $p, ?string $statusName): array
    {
        $todo = fn (string $text) => ['text' => $text, 'attention' => true];
        $wait = fn (?string $text) => ['text' => $text, 'attention' => false];

        if ($statusName === ProjectStatus::CANCELLED) {
            return $wait($p->customer_proceed_decision === Project::DECISION_CANCELLED ? 'The customer did not proceed' : null);
        }

        // Payments and disputes come first: they can arrive at any step, and after completion.
        $billings = $p->billings;
        if ($billings->contains(fn (Billing $b) => $b->hasOpenDispute())) {
            return $todo('Resolve the billing dispute');
        }
        if ($paying = $billings->first(fn (Billing $b) => (bool) $b->has_submitted_payment)) {
            return $todo('Verify the '.self::billLabel($paying->billing_type).' payment');
        }

        // Completion and the final bill are tracked separately: a completed project can still owe it.
        if ($statusName === ProjectStatus::COMPLETED) {
            $final = $billings->first(fn (Billing $b) => $b->billing_type === Billing::TYPE_FINAL_BILLING && $b->status !== Billing::STATUS_PAID && ! $b->has_verified_payment);
            if ($final === null) {
                return $wait(null);
            }

            $overdue = $final->status === Billing::STATUS_OVERDUE
                || ($final->due_date && $final->due_date->toDateString() < $this->now->toDateString());

            return $todo($overdue ? 'Final bill overdue' : 'Final bill unpaid');
        }

        $schedules = $p->schedules;

        return match ($statusName) {
            ProjectStatus::CONSULTATION => $this->consultationStep($p, $schedules, $todo, $wait),
            ProjectStatus::BOOKED => $p->ocular_visit_required === false
                ? $todo('Assign a Design Specialist')
                : $wait('Waiting for the customer to book the ocular visit'),
            ProjectStatus::SITE_ASSESSMENT => $this->ocularStep($p, $schedules, $todo, $wait),
            ProjectStatus::DESIGNING => $this->designStep($p, $todo, $wait),
            ProjectStatus::CONTRACT => $this->contractStep($p, $todo, $wait),
            ProjectStatus::FABRICATING => $schedules->contains(fn (ProjectSchedule $s) => $s->schedule_type === ProjectSchedule::TYPE_INSTALLATION && $s->needs_reschedule && in_array($s->schedule_status, ProjectSchedule::ACTIVE_STATUSES, true))
                ? $todo('Reschedule the installation for the new event date')
                : $this->executionStep($schedules, ProjectSchedule::TYPE_FABRICATION, 'fabrication', $todo, $wait),
            ProjectStatus::INSTALLING => $this->executionStep($schedules, ProjectSchedule::TYPE_INSTALLATION, 'installation', $todo, $wait),
            default => $wait(null),
        };
    }

    /** @param Collection<int, ProjectSchedule> $schedules */
    private function consultationStep(Project $p, Collection $schedules, callable $todo, callable $wait): array
    {
        if ($p->isOnHold()) {
            return $wait('On hold: the customer is still deciding');
        }

        $consultations = $schedules->where('schedule_type', ProjectSchedule::TYPE_CONSULTATION);
        if ($consultations->contains(fn (ProjectSchedule $s) => $s->schedule_status === ProjectSchedule::STATUS_COMPLETED && ! $s->outcome_exists)) {
            return $todo('Record the consultation outcome');
        }

        $booked = $consultations->first(fn (ProjectSchedule $s) => in_array($s->schedule_status, ProjectSchedule::ACTIVE_STATUSES, true));
        if ($booked) {
            // The outcome can be recorded once the consultation has ended.
            if ($booked->end_datetime->lte($this->now)) {
                return $todo('Record the consultation outcome');
            }
            if ($booked->meeting_mode === ProjectSchedule::MODE_ONLINE && blank($booked->meeting_link)) {
                return $todo('Send the meeting link for the consultation');
            }

            return $wait('Consultation on '.self::when($booked->start_datetime));
        }

        if ($consultations->contains('schedule_status', ProjectSchedule::STATUS_COMPLETED)) {
            return $wait('Waiting for the reservation fee payment');
        }

        return $wait('Waiting for the customer to book the consultation');
    }

    /** @param Collection<int, ProjectSchedule> $schedules */
    private function ocularStep(Project $p, Collection $schedules, callable $todo, callable $wait): array
    {
        $visit = $schedules
            ->where('schedule_type', ProjectSchedule::TYPE_OCULAR_VISIT)
            ->first(fn (ProjectSchedule $s) => $s->schedule_status !== ProjectSchedule::STATUS_CANCELLED);

        if ($visit === null) {
            return $wait('Waiting for the customer to book the ocular visit');
        }
        if ($visit->schedule_status === ProjectSchedule::STATUS_COMPLETED) {
            return $visit->outcome_exists ? $todo('Assign a Design Specialist') : $todo('Record the site assessment');
        }
        // Every booking waits for the PM to confirm it; a file sent back waits for the customer.
        $current = $p->siteAccessDocuments->filter(fn (SiteAccessDocument $d) => $d->replaced_at === null);
        if ($current->contains(fn (SiteAccessDocument $d) => $d->awaitsCustomer())) {
            return $wait('Waiting for the customer\'s site access documents');
        }
        if ($visit->schedule_status === ProjectSchedule::STATUS_PENDING) {
            return $todo('Confirm the ocular visit');
        }
        if ($current->contains(fn (SiteAccessDocument $d) => $d->status === SiteAccessDocument::STATUS_SUBMITTED)) {
            return $todo('Review the site access documents');
        }
        // The site assessment can be recorded once the visit has ended.
        if ($visit->end_datetime->lte($this->now)) {
            return $todo('Record the site assessment');
        }

        return $wait('Ocular visit on '.self::when($visit->start_datetime));
    }

    private function designStep(Project $p, callable $todo, callable $wait): array
    {
        if ($p->design_specialist_id === null) {
            return $todo('Assign a Design Specialist');
        }

        $latest = $p->designProposals
            ->where('status', DesignProposal::STATUS_SUBMITTED)
            ->sortByDesc('version_number')
            ->first();
        $designer = $p->designSpecialist?->first_name ?? 'the Design Specialist';

        $v = $latest?->version_number;
        $returned = $latest !== null && collect([$latest->pm_review_decision, $latest->owner_review_decision, $latest->customer_decision])
            ->contains(DesignProposal::REVISION_REQUESTED);

        // While the designer owes a version, a missing or overdue deadline needs the Project Manager.
        if ($latest === null || $returned) {
            $next = $latest === null ? 'the design proposal' : 'version '.($v + 1);

            if ($p->design_deadline === null) {
                return $todo("Set the deadline for {$next}");
            }
            if ($p->design_deadline->toDateString() < DesignDeadlines::today()->toDateString()) {
                return $todo(ucfirst($next).' is overdue (due '.$p->design_deadline->format('M j').')');
            }

            return $wait($latest === null ? "Waiting for {$designer} to submit the design proposal" : "Waiting for {$designer} to revise version {$v}");
        }

        return match (true) {
            $latest->pm_review_decision === DesignProposal::PENDING => $todo("Review version {$v} of the design proposal"),
            $latest->owner_review_decision === DesignProposal::PENDING => $wait("Version {$v} is with the Owner for review"),
            $latest->customer_decision === DesignProposal::PENDING => $wait("Version {$v} is with the customer for review"),
            default => $wait("Version {$v} was approved by the customer"),
        };
    }

    private function contractStep(Project $p, callable $todo, callable $wait): array
    {
        $contract = $p->contracts->sortByDesc('version_number')->first();

        return match (true) {
            $contract?->status === Contract::STATUS_SIGNED => $todo('Verify the signed contract'),
            $contract?->status === Contract::STATUS_ISSUED && $contract->correction_requested_at !== null => $todo('Correct the contract details the customer reported'),
            $contract !== null && $contract->version_number > 1 && $p->contracts->firstWhere('version_number', $contract->version_number - 1)?->status === Contract::STATUS_REJECTED
                => $wait('Waiting for the customer to sign the contract again'),
            default => $wait('Waiting for the customer to sign the contract'),
        };
    }

    /** @param Collection<int, ProjectSchedule> $schedules */
    private function executionStep(Collection $schedules, string $type, string $label, callable $todo, callable $wait): array
    {
        $work = $schedules
            ->where('schedule_type', $type)
            ->filter(fn (ProjectSchedule $s) => $s->schedule_status !== ProjectSchedule::STATUS_CANCELLED)
            ->sortByDesc('start_datetime')
            ->first();

        if ($work === null) {
            return $todo('Set the '.$label.' schedule');
        }
        if ($work->schedule_status === ProjectSchedule::STATUS_COMPLETED) {
            return $type === ProjectSchedule::TYPE_INSTALLATION
                ? $wait('Waiting for the final bill payment')
                : $wait(ucfirst($label).' is done');
        }
        if ($work->needs_reschedule) {
            return $todo('Reschedule the '.$label.' for the new event date');
        }
        if ($work->end_datetime->lte($this->now)) {
            return $todo('Record the '.$label.' as done');
        }

        return $wait(ucfirst($label).' from '.$work->start_datetime->format('M j').' to '.$work->end_datetime->format('M j'));
    }

    private static function billLabel(string $type): string
    {
        return match ($type) {
            Billing::TYPE_RESERVATION_FEE => 'reservation fee',
            Billing::TYPE_FINAL_BILLING => 'final bill',
            default => 'additional charge',
        };
    }

    /** "Dec 9, 10:00 AM". Accepts the immutable dates the models return as well as mutable ones. */
    private static function when(CarbonInterface $at): string
    {
        return $at->format('M j, g:i A');
    }
}

<?php

namespace App\Http\Controllers\ProjectManager;

use App\Http\Controllers\Controller;
use App\Models\AppointmentOutcome;
use App\Models\AppointmentOutcomeFile;
use App\Models\Billing;
use App\Models\Contract;
use App\Models\DesignProposal;
use App\Models\DesignProposalFile;
use App\Models\DesignProposalItem;
use App\Models\Employee;
use App\Models\Payment;
use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;
use App\Models\SiteAccessDocument;
use App\Services\ConsultationScheduler;
use App\Services\DesignDeadlines;
use App\Services\EventDates;
use App\Services\OcularVisitScheduler;
use App\Services\ExecutionSchedules;
use App\Services\DesignSpecialistProposals;
use App\Services\ProjectManagerBilling;
use App\Services\ProjectManagerLists;
use App\Support\DemoMode;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Project Manager > Projects: the list and one project's page (the wizard).
 *
 * The list sends one light row per project (ProjectManagerLists). The project page sends
 * the project in the shape the wizard expects (resources/js/data/project-manager/projects.ts,
 * type Project).
 */
class ProjectController extends Controller
{
    public const RELATIONS = [
        'serviceRequest.customer.user',
        'serviceRequest.eventType',
        'serviceRequest.services.service',
        'serviceRequest.files',
        'status',
        'schedules.outcome.recordedBy',
        'schedules.outcome.files',
        'siteAccessDocuments',
        'projectManager',
        'designSpecialist',
        // Every version's review columns; the newest one's lines and files load in designProposal().
        'designProposals',
        'serviceRequest.preliminaryLayout',
        'contracts.reviewer',
        'billings.payments.recordedBy',
        'schedules.changedBy',
        'schedules.assignedEmployee',
        'eventDateChanges',
    ];

    /** The database status → the status shown on the pages. */
    public const STATUS_NAMES = [
        ProjectStatus::CONSULTATION => 'Consultation',
        ProjectStatus::BOOKED => 'Ocular Visit',
        ProjectStatus::SITE_ASSESSMENT => 'Ocular Visit',
        ProjectStatus::DESIGNING => 'Proposal',
        ProjectStatus::CONTRACT => 'Contract',
        ProjectStatus::FABRICATING => 'Fabrication',
        ProjectStatus::INSTALLING => 'Installation',
        ProjectStatus::COMPLETED => 'Completed',
        ProjectStatus::CANCELLED => 'Cancelled',
    ];

    /** The database status → the wizard step the project is on (null: completed or cancelled). */
    private const STAGES = [
        ProjectStatus::CONSULTATION => 'consultation',
        ProjectStatus::BOOKED => 'ocularVisit',
        ProjectStatus::SITE_ASSESSMENT => 'ocularVisit',
        ProjectStatus::DESIGNING => 'design',
        ProjectStatus::CONTRACT => 'contract',
        ProjectStatus::FABRICATING => 'fabrication',
        ProjectStatus::INSTALLING => 'installation',
        ProjectStatus::COMPLETED => null,
        ProjectStatus::CANCELLED => null,
    ];

    /** The page's decision labels ↔ projects.customer_proceed_decision. */
    public const DECISIONS = [
        'Proceed' => Project::DECISION_PROCEED,
        'On hold' => Project::DECISION_HOLD,
        'Do not proceed' => Project::DECISION_CANCELLED,
    ];

    /** How the consultation notes are kept in appointment_outcomes.notes. */
    public const NOTE_ADDITIONAL = "\n\nAdditional details: ";

    public const NOTE_REASON = "\n\nReason for not proceeding: ";

    /** The Projects table: one light row per project, newest first (see ProjectManagerLists). */
    public function index(ProjectManagerLists $lists): Response
    {
        return Inertia::render('project-manager/projects', ['projects' => $lists->projects()]);
    }

    public function show(Request $request, Project $project, DesignSpecialistProposals $proposals): Response
    {
        // Each prop is a function, so a partial reload (such as opening a design version) runs only its own queries.
        return Inertia::render('project-manager/project-show', [
            'project' => function () use ($project) {
                $project->load(self::RELATIONS);

                return self::toArray($project);
            },
            // The Design Specialists the project can be assigned to
            'specialists' => fn () => self::specialists(),
            // The Fabrication and Installation Heads, only once the work can be planned.
            'setUpHeads' => fn () => in_array($project->loadMissing('status')->status->status_name, [ProjectStatus::FABRICATING, ProjectStatus::INSTALLING], true)
                ? ExecutionScheduleController::heads()
                : [],
            // One Head's other fabrication and installation work (?head=ID), for the date picker.
            'headCalendar' => Inertia::optional(fn () => ExecutionScheduleController::headCalendar($project, $request->integer('head'))),
            // One design proposal version's pop-up (?version=N): files, reviews, quotation and the designer's note.
            'versionDetail' => Inertia::optional(fn () => $proposals->versionDetail(
                $project,
                (int) $request->query('version'),
                fn (DesignProposalFile $f) => "/project-manager/projects/{$project->project_id}/design-proposal/files/{$f->proposal_file_id}",
            )),
            // The deadline calendar (?designer=ID): that designer's other deadlines and the closed days.
            'deadlineCalendar' => Inertia::optional(fn () => DesignDeadlines::calendar(
                $project->loadMissing('serviceRequest'),
                $request->integer('designer') ?: $project->design_specialist_id,
            )),
            // Other events per day, only when the Move event date pop-up opens.
            'eventCalendar' => Inertia::optional(fn () => app(EventDates::class)->calendar($project)),
            // The free ocular visit slots, only when the Reschedule pop-up opens.
            'ocularSlots' => Inertia::optional(fn () => [
                'slots' => app(OcularVisitScheduler::class)->forStaff()->availableSlots($project),
                'rules' => app(OcularVisitScheduler::class)->forStaff()->rules($project),
            ]),
        ]);
    }

    /** @return array<string, mixed> */
    public static function toArray(Project $p): array
    {
        // The request's project is this one: link it instead of loading it again.
        $p->serviceRequest->setRelation('project', $p);
        $request = ServiceRequestController::toArray($p->serviceRequest);
        $schedules = $p->schedules;

        $consultations = self::ofType($schedules, ProjectSchedule::TYPE_CONSULTATION);
        $booked = $consultations->first(fn (ProjectSchedule $s) => in_array($s->schedule_status, ProjectSchedule::ACTIVE_STATUSES, true));
        $held = $consultations->first(fn (ProjectSchedule $s) => $s->schedule_status === ProjectSchedule::STATUS_COMPLETED);
        $closed = $consultations->first(fn (ProjectSchedule $s) => $s->schedule_status === ProjectSchedule::STATUS_CANCELLED);

        $ocularVisits = self::ofType($schedules, ProjectSchedule::TYPE_OCULAR_VISIT);
        $ocular = $ocularVisits->first(fn (ProjectSchedule $s) => $s->schedule_status !== ProjectSchedule::STATUS_CANCELLED);

        $fee = $p->billings->first(fn (Billing $b) => $b->billing_type === Billing::TYPE_RESERVATION_FEE);
        $statusName = $p->status->status_name;

        return array_merge($request, [
            'id' => $p->project_id,
            'code' => (string) $p->project_code,
            'requestCode' => (string) $p->serviceRequest->request_code,
            'statusName' => self::STATUS_NAMES[$statusName] ?? $statusName,
            'stage' => self::STAGES[$statusName] ?? null,
            'onHold' => $p->isOnHold(),
            // The latest move of the event to a later date, with the reason.
            'eventMove' => EventDateController::latest($p),
            // Move event date and Cancel Project: after the consultation until the end of the event day.
            'canChangeEvent' => app(EventDates::class)->blockedReason($p) === null,

            'requestId' => $p->service_request_id,

            // Consultation
            'consultationAt' => $booked ? self::slot($booked) : null,
            'consultationNote' => ! $booked && ! $held ? $closed?->remarks : null,
            'consultation' => self::consultation($p, $held),
            // How the booked consultation is held: online (with the link sent) or face to face (with the place).
            'consultationMeeting' => $booked ? MeetingLinkController::page($booked) : null,
            'consultationBooking' => $booked ? self::booking($booked) : null,
            // Earlier bookings that were closed (rescheduled, did not attend, cancelled), newest first.
            'consultationHistory' => $consultations
                ->filter(fn (ProjectSchedule $s) => $s->schedule_status === ProjectSchedule::STATUS_CANCELLED)
                ->map(fn (ProjectSchedule $s) => [
                    'id' => $s->schedule_id,
                    'date' => $s->start_datetime->toDateString(),
                    'startTime' => $s->start_datetime->format('H:i'),
                    'remarks' => $s->remarks,
                ])->values()->all(),

            // Ocular Visit: the reservation fee
            'reservationFee' => [
                'amount' => $fee ? (float) $fee->amount : $p->serviceRequest->reservationFee(),
                'paid' => $fee !== null && ($fee->status === Billing::STATUS_PAID
                    || $fee->payments->contains('status', Payment::STATUS_VERIFIED)),
            ],
            // Ocular Visit: the site assessment
            'ocularVisitAt' => $ocular ? self::slot($ocular) : null,
            'ocularVisitStatus' => $ocular?->schedule_status, // pending | tentative | confirmed | completed
            'siteAccessDocuments' => $p->siteAccessDocuments->whereNull('replaced_at')->reject(fn (SiteAccessDocument $d) => $d->isRequest())->sortBy('document_type')
                ->map(fn (SiteAccessDocument $d) => self::document($p, $d))->values()->all(),
            'siteAssessment' => self::siteAssessment($p, $ocular),
            // The booked visit (not yet held) and the earlier bookings that were closed, newest first.
            'ocularBooking' => self::ocularBooking($p, $ocularVisits),
            'ocularHistory' => $ocularVisits
                ->filter(fn (ProjectSchedule $s) => $s->schedule_status === ProjectSchedule::STATUS_CANCELLED)
                ->map(fn (ProjectSchedule $s) => [
                    'id' => $s->schedule_id,
                    'date' => $s->start_datetime->toDateString(),
                    'startTime' => $s->start_datetime->format('H:i'),
                    'remarks' => $s->remarks,
                ])->values()->all(),
            // Proposal: the Design Specialist and the proposal deadline
            'assignment' => $p->designSpecialist ? [
                'specialistId' => $p->designSpecialist->employee_id,
                'specialistName' => $p->designSpecialist->full_name,
                'assignedBy' => $p->projectManager?->full_name ?? 'Project Manager',
                'assignedAt' => ($p->design_assigned_at ?? $p->updated_at)->toIso8601String(),
                'deadline' => DesignDeadlines::state($p),
            ] : null,
            // Proposal: the newest version
            'designProposal' => self::designProposal($p, $request['customer']['name']),
            // Contract
            'contract' => self::contract($p),
            // Contract: the bills issued after the contract and every payment
            'billings' => array_values(array_map(fn (array $b) => $b['page'], self::bills($p))),
            'payments' => self::payments($p),
            // Billing disputes
            'disputes' => self::disputes($p),
            // Every bill as a card linking to its page in Billing & Payments.
            'billCards' => app(ProjectManagerBilling::class)->cards($p->billings),
            // Fabrication and Installation; what the team does at the venue (custom projects choose it).
            'siteScope' => $p->siteScope(),
            'execution' => ExecutionScheduleController::page($p, app(ExecutionSchedules::class)),
            'statusUpdates' => ProjectStatusController::page($p),
        ]);
    }

    /**
     * The Design Specialists to choose from, fewest active projects first, with their next
     * proposal deadline and how many are overdue.
     *
     * @return list<array{id: int, name: string, activeProjects: int, nextDeadline: string|null, overdue: int}>
     */
    private static function specialists(): array
    {
        $designing = Project::query()
            ->where('current_status_id', ProjectStatus::idFor(ProjectStatus::DESIGNING))
            ->whereNotNull('design_specialist_id')
            ->with([
                'status',
                'designProposals:design_proposal_id,project_id,version_number,status,pm_review_decision,owner_review_decision,customer_decision',
            ])
            ->get(['project_id', 'service_request_id', 'current_status_id', 'design_specialist_id', 'design_deadline'])
            ->groupBy('design_specialist_id');

        $today = DesignDeadlines::today()->toDateString();

        return DesignAssignmentController::specialists()->orderBy('first_name')->orderBy('last_name')->get()
            ->map(function (Employee $e) use ($designing, $today) {
                $mine = $designing->get($e->employee_id, collect());
                $working = $mine->filter(fn (Project $p) => $p->design_deadline !== null && DesignDeadlines::designerWorking($p));
                $dates = $working->map(fn (Project $p) => $p->design_deadline->toDateString());

                return [
                    'id' => $e->employee_id,
                    'name' => $e->full_name,
                    'activeProjects' => $mine->count(),
                    'nextDeadline' => $dates->filter(fn (string $d) => $d >= $today)->sort()->first(),
                    'overdue' => $dates->filter(fn (string $d) => $d < $today)->count(),
                ];
            })
            ->sortBy([['activeProjects', 'asc'], ['name', 'asc']])
            ->values()->all();
    }

    /**
     * The contract in the page's shape, or null before it is issued: the newest version
     * with its files, the final bill, what the customer reported as wrong, the event
     * details the Project Manager can correct before it is signed, and the earlier versions.
     */
    private static function contract(Project $p): ?array
    {
        $versions = $p->contracts->sortByDesc('version_number')->values();
        $current = $versions->first();

        if ($current === null) {
            return null;
        }

        $base = "/project-manager/projects/{$p->project_id}/contracts";
        $version = fn (Contract $c) => [
            'id' => $c->contract_id,
            'code' => $c->code(),
            'version' => $c->version_number,
            'status' => $c->status, // issued | signed | verified | rejected | replaced
            'issuedAt' => $c->issued_at->toIso8601String(),
            'file' => ['name' => $c->downloadName(), 'url' => "{$base}/{$c->contract_id}/file?file=contract"],
            'signedFile' => $c->signed_contract_path ? [
                'name' => $c->downloadName('signed'),
                'url' => "{$base}/{$c->contract_id}/file",
                'extension' => $c->signedExtension(),
            ] : null,
            'executedFile' => $c->executed_contract_path ? [
                'name' => $c->downloadName('executed'),
                'url' => "{$base}/{$c->contract_id}/file?file=executed",
            ] : null,
            'signedAt' => $c->signed_at?->toIso8601String(),
            'signMethod' => $c->sign_method,
            'signerName' => $c->signer_name,
            'reviewedBy' => $c->reviewed_at ? ($c->reviewer?->name ?? 'Project Manager') : null,
            'reviewedAt' => $c->reviewed_at?->toIso8601String(),
            'rejectionReason' => $c->rejection_reason,
            'replacedReason' => $c->replaced_reason,
            'correction' => $c->correction_requested_at ? [
                'note' => (string) $c->correction_note,
                'requestedAt' => $c->correction_requested_at->toIso8601String(),
            ] : null,
        ];

        $request = $p->serviceRequest;
        $time = fn (?string $t) => $t ? substr($t, 0, 5) : null;
        $final = $p->billings->where('billing_type', Billing::TYPE_FINAL_BILLING)->sortBy('billing_id')->first();

        return $version($current) + [
            'amount' => (float) ($current->contract_data['quotation']['total'] ?? 0),
            'finalBill' => $final ? ['amount' => (float) $final->amount, 'dueDate' => $final->due_date->toDateString()] : null,
            'canEdit' => $p->status->status_name === ProjectStatus::CONTRACT && $current->status === Contract::STATUS_ISSUED,
            'details' => [
                'venue' => $request->venue,
                'guests' => $request->guest_count,
                'startTime' => $time($request->event_start_time),
                'endTime' => $time($request->event_end_time),
            ],
            'history' => $versions->slice(1)->map($version)->values()->all(),
        ];
    }

    private const FILE_CATEGORIES = [
        DesignProposalFile::CATEGORY_2D => '2D design',
        DesignProposalFile::CATEGORY_3D => '3D visualization',
        DesignProposalFile::CATEGORY_OTHER => 'Other',
    ];

    /**
     * The newest submitted design proposal in the page's shape, or null.
     * Status: Submitted (waiting for the PM) → Awaiting Owner → Awaiting Customer → Approved;
     * Returned for Revision when the PM, the Owner or the customer sent it back.
     */
    private static function designProposal(Project $p, string $customerName): ?array
    {
        $d = DesignProposalController::latest($p);
        if ($d === null) {
            return null;
        }

        $d->loadMissing(['items', 'files', 'designSpecialist']);
        $at = fn ($time) => ($time ?? $d->updated_at)->toIso8601String();
        $pm = $p->projectManager?->full_name ?? 'Project Manager';
        $pmReview = ['remarks' => $d->pm_remarks, 'reviewedBy' => $pm, 'reviewedAt' => $at($d->pm_reviewed_at)];

        [$status, $review] = match (true) {
            $d->pm_review_decision === DesignProposal::PENDING => ['Submitted', null],
            $d->pm_review_decision === DesignProposal::REVISION_REQUESTED => ['Returned for Revision', ['decision' => 'return'] + $pmReview],
            $d->owner_review_decision === DesignProposal::PENDING => ['Awaiting Owner', ['decision' => 'approve'] + $pmReview],
            $d->owner_review_decision === DesignProposal::REVISION_REQUESTED => ['Returned for Revision', [
                'decision' => 'return', 'remarks' => $d->owner_remarks, 'reviewedBy' => 'Owner', 'reviewedAt' => $at($d->owner_reviewed_at),
            ]],
            $d->customer_decision === DesignProposal::PENDING => ['Awaiting Customer', ['decision' => 'approve'] + $pmReview],
            $d->customer_decision === DesignProposal::REVISION_REQUESTED => ['Returned for Revision', [
                'decision' => 'return', 'remarks' => $d->customer_remarks, 'reviewedBy' => $customerName.' (customer)', 'reviewedAt' => $at($d->decision_date),
            ]],
            default => ['Approved', [
                'decision' => 'approve', 'remarks' => $d->customer_remarks, 'reviewedBy' => $customerName.' (customer)', 'reviewedAt' => $at($d->decision_date),
            ]],
        };

        $url = fn (DesignProposalFile $f) => "/project-manager/projects/{$p->project_id}/design-proposal/files/{$f->proposal_file_id}";

        return [
            'version' => $d->version_number,
            'status' => $status,
            'submittedBy' => $d->designSpecialist?->full_name ?? $p->designSpecialist?->full_name ?? 'Design Specialist',
            'submittedAt' => $at($d->submitted_at),
            'notes' => (string) $d->designer_notes,
            'files' => $d->files->where('is_current', true)->values()
                ->map(fn (DesignProposalFile $f) => ['name' => $f->file_name, 'url' => $url($f), 'category' => self::FILE_CATEGORIES[$f->file_category] ?? 'Other'])
                ->all(),
            'externalLink' => $d->external_link,
            // The designer's lines; the Project Manager edits them when approving (no discount),
            // and adds the Logistics and venue lines.
            'quotation' => $d->items->isEmpty() ? null : [
                'items' => $d->items->map(fn (DesignProposalItem $i) => [
                    'id' => 'item-'.$i->item_id,
                    'section' => $i->section ?: DesignProposalItem::SECTION_DECOR,
                    'description' => $i->item_name,
                    'quantity' => (int) $i->quantity,
                    'unit' => $i->unit,
                    'unitPrice' => (float) $i->unit_price,
                ])->concat($status === 'Submitted' ? self::carriedLogistics($d) : [])->values()->all(),
                'discount' => 0,
            ],
            'review' => $review,
            // Every submitted version, newest first (the table); a version's details load when it's opened.
            'history' => $p->designProposals
                ->where('status', DesignProposal::STATUS_SUBMITTED)
                ->sortByDesc('version_number')
                ->map(fn (DesignProposal $v) => DesignSpecialistProposals::versionRow($v))
                ->values()
                ->all(),
            // Why the version before this one was returned, shown while this one is reviewed
            'previousReturn' => self::previousReturn($p, $d, $customerName),
            // The next version's deadline the Return pop-up starts with
            'suggestedDeadline' => $d->pm_review_decision === DesignProposal::PENDING ? DesignDeadlines::automatic($p)?->toDateString() : null,
            // What the final total is compared with
            'estimate' => self::estimate($p),
            // The finalized quotation PDF, once the Project Manager approved this version
            'quotationPdfUrl' => $d->pm_review_decision === DesignProposal::APPROVED ? "/project-manager/projects/{$p->project_id}/design-proposal/quotation" : null,
        ];
    }

    /**
     * Who returned the version before this one and why, or null.
     *
     * @return array{version: int, by: string, remarks: string|null, at: string}|null
     */
    private static function previousReturn(Project $p, DesignProposal $d, string $customerName): ?array
    {
        $prev = $p->designProposals
            ->where('status', DesignProposal::STATUS_SUBMITTED)
            ->where('version_number', '<', $d->version_number)
            ->sortByDesc('version_number')
            ->first();

        [$by, $remarks, $at] = match (true) {
            $prev === null => [null, null, null],
            $prev->pm_review_decision === DesignProposal::REVISION_REQUESTED => [$p->projectManager?->full_name ?? 'The Project Manager', $prev->pm_remarks, $prev->pm_reviewed_at],
            $prev->owner_review_decision === DesignProposal::REVISION_REQUESTED => ['The Owner', $prev->owner_remarks, $prev->owner_reviewed_at],
            $prev->customer_decision === DesignProposal::REVISION_REQUESTED => [$customerName.' (customer)', $prev->customer_remarks, $prev->decision_date],
            default => [null, null, null],
        };

        return $by === null ? null : [
            'version' => $prev->version_number,
            'by' => $by,
            'remarks' => $remarks,
            'at' => ($at ?? $prev->updated_at)->toIso8601String(),
        ];
    }

    /**
     * What the final quotation is compared with: the initial quotation of a standard
     * request's preliminary layout, or the customer's budget (as agreed at the consultation).
     *
     * @return array{kind: 'initial'|'budget', amount: float|null, min: float|null, max: float|null}
     */
    public static function estimate(Project $p): array
    {
        $r = $p->serviceRequest;
        $layout = $r->isCustom() ? null : $r->preliminaryLayout;

        if ($layout !== null && (float) $layout->total_initial_cost > 0) {
            return ['kind' => 'initial', 'amount' => (float) $layout->total_initial_cost, 'min' => null, 'max' => null];
        }

        $min = $r->budget_min !== null ? (float) $r->budget_min : null;
        $max = $r->budget_max !== null ? (float) $r->budget_max : null;

        return ['kind' => 'budget', 'amount' => $max ?? $min, 'min' => $min, 'max' => $max];
    }

    /** The site assessment recorded on the held ocular visit, or null. */
    private static function siteAssessment(Project $p, ?ProjectSchedule $visit): ?array
    {
        $outcome = $visit?->schedule_status === ProjectSchedule::STATUS_COMPLETED ? $visit->outcome : null;
        $report = $outcome?->files->firstWhere('file_type', AppointmentOutcomeFile::TYPE_REPORT);

        if ($outcome === null || $report === null) {
            return null;
        }

        $url = fn (AppointmentOutcomeFile $f) => "/project-manager/projects/{$p->project_id}/site-assessment/files/{$f->outcome_file_id}";

        return [
            'assessedOn' => $visit->start_datetime->toDateString(), // the visit's date
            'startTime' => $visit->start_datetime->format('H:i'),
            'endTime' => $visit->end_datetime->format('H:i'),
            'ownership' => $visit->venue_ownership,
            'findings' => $outcome->notes,
            'report' => [
                'name' => $report->file_name,
                'url' => $url($report),
                'type' => $report->extension() === 'docx' ? 'docx' : 'pdf',
            ],
            'photos' => $outcome->files->where('file_type', AppointmentOutcomeFile::TYPE_PHOTO)
                ->map(fn (AppointmentOutcomeFile $f) => ['id' => $f->outcome_file_id, 'name' => $f->file_name, 'url' => $url($f)])
                ->values()->all(),
            'recordedBy' => $outcome->recordedBy?->name ?? 'Project Manager',
            'recordedAt' => $outcome->recorded_at->toIso8601String(),
        ];
    }

    /**
     * The booked ocular visit that is not held yet: when, whose venue, its status, from when
     * the outcome can be recorded, and both site access documents (null when not uploaded).
     *
     * @param  Collection<int, ProjectSchedule>  $visits
     * @return array<string, mixed>|null
     */
    private static function ocularBooking(Project $p, Collection $visits): ?array
    {
        $s = $visits->first(fn (ProjectSchedule $v) => in_array($v->schedule_status, ProjectSchedule::ACTIVE_STATUSES, true));

        if ($s === null) {
            return null;
        }

        $current = $p->siteAccessDocuments->whereNull('replaced_at');

        return [
            'date' => $s->start_datetime->toDateString(),
            'startTime' => $s->start_datetime->format('H:i'),
            'endTime' => $s->end_datetime->format('H:i'),
            'ownership' => $s->venue_ownership, // own_property | third_party on older bookings, else null
            'status' => $s->schedule_status, // pending (waiting for the PM) | confirmed
            'venue' => (string) $p->serviceRequest->venue,
            'recordFrom' => Carbon::parse($s->end_datetime->format('Y-m-d H:i:s'), ConsultationScheduler::TIMEZONE)->toIso8601String(),
            'recordEarly' => DemoMode::isOn(),
            // Optional for every visit: both slots, with the file when the customer sent one.
            'documents' => collect(SiteAccessDocument::TYPES)->map(function (string $label, string $type) use ($p, $current) {
                $d = $current->firstWhere('document_type', $type);

                return [
                    'type' => $type,
                    'label' => $label,
                    // Asked for by our team and not sent yet: the reason.
                    'requested' => $d?->isRequest() ? (string) $d->remarks : null,
                    'file' => $d && ! $d->isRequest() ? [
                        'id' => $d->document_id,
                        'name' => $d->file_name,
                        'url' => "/project-manager/projects/{$p->project_id}/site-access-documents/{$d->document_id}",
                        'isImage' => in_array(strtolower(pathinfo($d->file_name, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp'], true),
                        'status' => $d->status, // submitted | approved | rejected
                        'remarks' => $d->remarks,
                        'uploadedAt' => $d->uploaded_at?->toIso8601String(),
                    ] : null,
                ];
            })->values()->all(),
        ];
    }

    /** One current site access document in the page's shape. */
    private static function document(Project $p, SiteAccessDocument $d): array
    {
        return [
            'id' => $d->document_id,
            'type' => SiteAccessDocument::TYPES[$d->document_type] ?? $d->document_type,
            'name' => $d->file_name,
            'url' => "/project-manager/projects/{$p->project_id}/site-access-documents/{$d->document_id}",
            'status' => ucfirst($d->status), // Submitted | Approved | Rejected
            'remarks' => $d->remarks,
            'uploadedAt' => $d->uploaded_at?->toIso8601String(),
        ];
    }
        /**
     * The customer's billing disputes, newest first. A reservation fee dispute
     * shows on the Reservation Fee part; the others on Payments.
     *
     * @return list<array<string, mixed>>
     */
    private static function disputes(Project $p): array
    {
        $types = collect(self::bills($p))->mapWithKeys(fn (array $b) => [$b['model']->billing_id => $b['type']]);

        return $p->billings
            ->whereNotNull('dispute_status')
            ->sortByDesc('billing_id')
            ->map(fn (Billing $b) => DisputeController::page($p, $b, $types[$b->billing_id] ?? 'Reservation Fee'))
            ->values()
            ->all();
    }
    /**
     * The bills after the contract, oldest first, with the page's type: the first final
     * billing is the down payment, the second the remaining balance ("Final Payment").
     *
     * @return list<array{model: Billing, type: string, page: array<string, mixed>}>
     */
    private static function bills(Project $p): array
    {
        return $p->billings
            ->whereIn('billing_type', [Billing::TYPE_FINAL_BILLING, Billing::TYPE_ADDITIONAL_CHARGE])
            ->sortBy('billing_id')
            ->map(function (Billing $b) {
                $type = $b->billing_type === Billing::TYPE_ADDITIONAL_CHARGE ? 'Additional Charge' : 'Final Bill';

            // Additional charges keep the details and the reason together in description.
                [$details, $reason] = $type === 'Additional Charge'
                    ? AdditionalChargeController::split($b->description)
                    : [$b->description, null];

                return ['model' => $b, 'type' => $type, 'page' => [
                                        'id' => $b->billing_id,
                    'type' => $type,
                    'amount' => (float) $b->amount,
                    'issuedAt' => $b->issued_at->toIso8601String(),
                    'description' => $details,
                    'reason' => $reason,
                    'recordedBy' => null, // not stored
                ]];
            })
            ->values()
            ->all();
    }

    /**
     * Every payment the customer made: the reservation fee's and the bills', oldest first.
     *
     * @return list<array<string, mixed>>
     */
    private static function payments(Project $p): array
    {
        $fee = $p->billings->firstWhere('billing_type', Billing::TYPE_RESERVATION_FEE);
        $list = $fee ? $fee->payments->map(fn (Payment $pay) => self::payment($pay, 'Reservation Fee'))->all() : [];

        foreach (self::bills($p) as $bill) {
            foreach ($bill['model']->payments as $pay) {
                $list[] = self::payment($pay, $bill['type']);
            }
        }

        usort($list, fn (array $a, array $b) => $a['id'] <=> $b['id']);

        return $list;
    }
    /** The page's payment statuses ↔ payments.status. */
    private const PAYMENT_STATUSES = [
        Payment::STATUS_SUBMITTED => 'For Verification',
        Payment::STATUS_VERIFIED => 'Verified',
        Payment::STATUS_REJECTED => 'Rejected',
    ];

    private const PAYMENT_METHODS = [
        Payment::METHOD_QR_PH => 'QR Ph',
        Payment::METHOD_CASH => 'Cash',
        Payment::METHOD_CHEQUE => 'Cheque',
    ];

    /**
     * One payment in the page's shape (resources/js/data/project-manager/payments.ts, type Payment).
     * The database does not store who reviewed a payment, or when a rejection was made.
     *
     * @return array<string, mixed>
     */
    public static function payment(Payment $pay, string $type): array
    {
        $decided = $pay->status !== Payment::STATUS_SUBMITTED;

        return [
            'id' => $pay->payment_id,
            'code' => (string) $pay->payment_code,
            'billingId' => $type === 'Reservation Fee' ? null : $pay->billing_id,
            'type' => $type,
            'amount' => (float) $pay->amount_paid,
            'method' => self::PAYMENT_METHODS[$pay->payment_method] ?? $pay->payment_method,
            'referenceNo' => $pay->payment_method === Payment::METHOD_CHEQUE ? 'Cheque '.$pay->payment_reference : $pay->payment_reference,
            'paidOn' => $pay->payment_date->toDateString(),
            'receipt' => $pay->receipt_file_path
                ? ['name' => $pay->receipt_file_name ?: basename($pay->receipt_file_path), 'url' => "/project-manager/payments/{$pay->payment_id}/receipt"]
                : null,
            'chequeNo' => $pay->payment_method === Payment::METHOD_CHEQUE ? $pay->payment_reference : null, // kept in payment_reference
            'submittedAt' => $pay->submitted_at->toIso8601String(),
            'status' => self::PAYMENT_STATUSES[$pay->status] ?? $pay->status,
            'review' => $decided ? [
                'remarks' => $pay->remarks,
                'reviewedBy' => $pay->payment_method !== Payment::METHOD_QR_PH ? ($pay->recordedBy?->name ?? 'Project Manager') : 'Project Manager', // cash / cheque: who recorded it
                'reviewedAt' => $pay->verified_at?->toIso8601String(),
            ] : null,
        ];
    }
    /** The consultation the Project Manager recorded, or null. */
    private static function consultation(Project $p, ?ProjectSchedule $held): ?array
    {
        if ($held === null) {
            return null;
        }

        /** @var AppointmentOutcome|null $outcome */
        $outcome = $held->outcome;
        [$summary, $additional, $reason] = self::splitNotes($outcome?->notes);

        $file = $outcome?->files->firstWhere('file_type', AppointmentOutcomeFile::TYPE_ATTACHMENT);

        return [
            'outcome' => 'Completed',
            'summary' => $summary,
            'additionalNotes' => $additional,
            'ocularVisit' => ['required' => (bool) $p->ocular_visit_required],
            'decision' => array_search($p->customer_proceed_decision, self::DECISIONS, true) ?: 'On hold',
            'decisionReason' => $reason,
            'recordedBy' => $outcome?->recordedBy?->name ?? 'Project Manager',
            'recordedAt' => ($outcome?->recorded_at ?? $held->end_datetime)->toIso8601String(),
            'date' => $held->start_datetime->toDateString(),
            'startTime' => $held->start_datetime->format('H:i'),
            'endTime' => $held->end_datetime->format('H:i'),
            'mode' => $held->meeting_mode,
            'place' => $held->meeting_place ?: null,
            'notesFile' => $file ? [
                'id' => $file->outcome_file_id,
                'name' => $file->file_name,
                'url' => "/project-manager/projects/{$p->project_id}/site-assessment/files/{$file->outcome_file_id}",
                'viewable' => $file->isViewable(),
            ] : null,
            'requestChanges' => $outcome?->request_changes ?: null,
        ];
    }

        /**
     * "Summary\n\nAdditional details: ...\n\nReason for not proceeding: ..." → its three parts.
     *
     * @return array{0: string, 1: string|null, 2: string|null}
     */
    public static function splitNotes(?string $notes): array
    {
        $notes = (string) $notes;
        $reason = null;
        $additional = null;

        if (($at = strpos($notes, self::NOTE_REASON)) !== false) {
            $reason = substr($notes, $at + strlen(self::NOTE_REASON));
            $notes = substr($notes, 0, $at);
        }

        if (($at = strpos($notes, self::NOTE_ADDITIONAL)) !== false) {
            $additional = substr($notes, $at + strlen(self::NOTE_ADDITIONAL));
            $notes = substr($notes, 0, $at);
        }

        return [$notes, $additional, $reason];
    }

    /**
     * A new version comes from the designer without logistics lines: while it waits for the
     * Project Manager, the Logistics and venue lines of the last version the PM approved are
     * offered again (as new lines), so the ingress/egress fee and the rest are not retyped.
     *
     * @return list<array<string, mixed>>
     */
    private static function carriedLogistics(DesignProposal $d): array
    {
        if ($d->items->contains('section', DesignProposalItem::SECTION_LOGISTICS)) {
            return [];
        }

        $previous = DesignProposal::query()
            ->where('project_id', $d->project_id)
            ->where('version_number', '<', $d->version_number)
            ->where('pm_review_decision', DesignProposal::APPROVED)
            ->orderByDesc('version_number')
            ->first();

        if ($previous === null) {
            return [];
        }

        return $previous->items()->where('section', DesignProposalItem::SECTION_LOGISTICS)->get()
            ->map(fn (DesignProposalItem $i) => [
                'id' => 'carried-'.$i->item_id,
                'section' => DesignProposalItem::SECTION_LOGISTICS,
                'description' => $i->item_name,
                'quantity' => (int) $i->quantity,
                'unit' => $i->unit,
                'unitPrice' => (float) $i->unit_price,
            ])->values()->all();
    }

    /** @return Collection<int, ProjectSchedule> newest first */
    private static function ofType(Collection $schedules, string $type): Collection
    {
        return $schedules
            ->where('schedule_type', $type)
            ->sortByDesc(fn (ProjectSchedule $s) => [$s->start_datetime->timestamp, $s->schedule_id])
            ->values();
    }

    /**
     * The booked consultation: when, how it is held, and from when its outcome can be recorded.
     *
     * @return array<string, mixed>
     */
    private static function booking(ProjectSchedule $s): array
    {
        return [
            'date' => $s->start_datetime->toDateString(),
            'startTime' => $s->start_datetime->format('H:i'),
            'endTime' => $s->end_datetime->format('H:i'),
            'mode' => $s->meeting_mode, // online | face_to_face
            'place' => $s->meeting_place ?: null,
            'link' => $s->meeting_link ?: null,
            'linkSentAt' => $s->meeting_link_sent_at?->toIso8601String(),
            // Recording opens at the end time (Philippine time); the page compares it with the clock.
            'recordFrom' => Carbon::parse($s->end_datetime->format('Y-m-d H:i:s'), ConsultationScheduler::TIMEZONE)->toIso8601String(),
            // Demo mode lets the outcome be recorded before the start time.
            'recordEarly' => DemoMode::isOn(),
        ];
    }

    /** "2026-11-30T10:00" (Manila time, as stored). */
    private static function slot(ProjectSchedule $s): string
    {
        return $s->start_datetime->format('Y-m-d\TH:i');
    }
}
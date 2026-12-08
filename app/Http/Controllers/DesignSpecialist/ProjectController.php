<?php

namespace App\Http\Controllers\DesignSpecialist;

use App\Http\Controllers\Controller;
<<<<<<< HEAD
use App\Http\Controllers\ProjectManager\ProjectController as PmProjectController;
use App\Http\Controllers\ProjectManager\ServiceRequestController as PmServiceRequestController;
use App\Models\AppointmentOutcomeFile;
use App\Models\DesignProposal;
use App\Models\DesignProposalFile;
use App\Models\DesignProposalItem;
use App\Models\Employee;
use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;
use App\Models\ServiceRequestFile;
use Illuminate\Database\Eloquent\Builder;
=======
use App\Http\Controllers\Customer\ProjectController as CustomerProjectController;
use App\Http\Controllers\Customer\RequestController;
use App\Http\Controllers\ProjectManager\ProjectController as PmProjectController;
use App\Models\AppointmentOutcomeFile;
use App\Models\DesignProposal;
use App\Models\Employee;
use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Models\ServiceRequestFile;
use App\Services\DesignSpecialistProposals;
>>>>>>> 6e7726949847dd7ceaaebb88dfb950450ce110d3
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
<<<<<<< HEAD
 * Backlog #22: the Design Specialist's assigned projects.
 * A project shows here once the Project Manager assigns this specialist (backlog #21).
 */
class ProjectController extends Controller
{
    public const RELATIONS = [
        'serviceRequest.customer.user',
        'serviceRequest.eventType',
        'serviceRequest.services.service',
        'serviceRequest.files',
        'status',
        'projectManager',
        'schedules.outcome.files',
        'designProposals.items',
        'designProposals.files',
    ];

    public function index(Request $request): Response
    {
        $projects = self::assignedTo(self::employee($request))
            ->with(self::RELATIONS)
            ->orderByDesc('design_assigned_at')
            ->get();

        return Inertia::render('design-specialist/Assigned_Projects', [
            'projects' => $projects->map(fn ($p) => self::summary($p))->values(),
            'project' => null,
        ]);
    }

    public function show(Request $request, Project $project): Response
    {
        self::ensureAssigned($request, $project);
        $project->load(self::RELATIONS);

        return Inertia::render('design-specialist/Assigned_Projects', [
            'projects' => [],
            'project' => self::detail($project),
        ]);
    }

    /** A file the customer attached to the service request (references). */
=======
 * The Design Specialist reviews their assigned projects, project
 * updates and revision requests.
 *
 *   - no dashboard: the role lands on this table (customer-style shell and list);
 *   - columns: code, project (title + what's next), customer full name, design
 *     deadline (instead of the event date; empty until the PM side sets it), design status;
 *   - approved projects stay listed, under "Closed".
 *
 * The design status comes from the project's newest submitted design proposal
 * (the PM → Owner → customer review columns), so no new table is needed.
 */
class ProjectController extends Controller
{
    public function index(Request $request): Response
    {
        $employee = Employee::query()->where('user_id', $request->user()->id)->first();

        $projects = $employee === null ? collect() : Project::query()
            ->where('design_specialist_id', $employee->employee_id)
            ->with(['status', 'serviceRequest.customer', 'serviceRequest.eventType', 'designProposals'])
            ->orderByDesc('design_assigned_at')
            ->orderByDesc('project_id')
            ->get();

        return Inertia::render('design-specialist/projects', [
            'employeeMissing' => $employee === null,
            'items' => $projects->map(fn (Project $p) => self::row($p))->values(),
        ]);
    }

    /**
     * One assigned project (backlog #22 and #23), decided with the user (Dec 4):
     *   - header: code, design status, title, customer, event date, design deadline, and
     *     a "What to do now" band;
     *   - two tabs: Proposal (the version being prepared, the remarks of a returned
     *     version, and the version history) and Brief, with sub-tabs Request details,
     *     Consultation and Ocular visit (everything needed to make the design).
     *
     * Only the header and the Proposal tab (with the version history as a table) come with
     * the page. Each Brief section, and each version's details for its pop-up, is an optional
     * prop: the browser asks for it the first time it is opened, so nothing unopened is queried.
     */
    public function show(Request $request, Project $project, DesignSpecialistProposals $proposals): Response
    {
        self::ensureAssigned($request, $project);

        // Each prop loads only what it needs, inside its own function: opening a Brief tab or
        // a version (a partial reload) runs only that prop's queries, not the header's.
        // (The database is remote, so every query is a round trip: keep them few.)
        return Inertia::render('design-specialist/project-show', [
            'project' => function () use ($project) {
                // One round of eager loading for the header and the Proposal tab together.
                $project->loadMissing(['status', 'serviceRequest.customer', 'serviceRequest.eventType', 'designProposals']);

                return self::header($project);
            },
            'proposal' => fn () => $proposals->page($project),
            // "Copy from version N / the initial quotation": deferred, so the page shows first.
            'copyFrom' => Inertia::defer(fn () => $proposals->copyFrom($project), 'proposal'),
            'requestDetails' => Inertia::optional(fn () => self::requestDetails($project)),
            'consultation' => Inertia::optional(fn () => self::consultation($project)),
            'ocularVisit' => Inertia::optional(fn () => self::ocularVisit($project)),
            // The version pop-up (?version=37): one submitted version's files, reviews and quotation.
            'versionDetail' => Inertia::optional(fn () => $proposals->versionDetail($project, (int) $request->query('version'))),
        ]);
    }

    /** Opens a reference file the customer attached to the request (?download=1 to download it). */
>>>>>>> 6e7726949847dd7ceaaebb88dfb950450ce110d3
    public function requestFile(Request $request, Project $project, ServiceRequestFile $file): StreamedResponse
    {
        self::ensureAssigned($request, $project);
        abort_unless((int) $file->service_request_id === (int) $project->service_request_id, 404);

<<<<<<< HEAD
        return self::stream($request, $file->file_path, $file->file_name);
    }

    /** The site assessment report / photos recorded by the Project Manager. */
    public function siteFile(Request $request, Project $project, AppointmentOutcomeFile $file): StreamedResponse
    {
        self::ensureAssigned($request, $project);
        $file->loadMissing('outcome.schedule');
        abort_unless((int) $file->outcome?->schedule?->project_id === (int) $project->project_id, 404);

        return self::stream($request, $file->file_path, $file->file_name);
    }

    /** A file of one of this project's design proposal versions. */
    public function designFile(Request $request, Project $project, DesignProposalFile $file): StreamedResponse
    {
        self::ensureAssigned($request, $project);
        $file->loadMissing('proposal');
        abort_unless((int) $file->proposal->project_id === (int) $project->project_id, 404);

        return self::stream($request, $file->file_path, $file->file_name);
    }

    /* ---------- shared helpers (also used by DesignProposalController and DashboardController) ---------- */

    /** The logged-in user's employee record (a Design Specialist account must have one). */
    public static function employee(Request $request): Employee
    {
        $employee = Employee::query()->where('user_id', $request->user()->id)->first();
        abort_if($employee === null, 403, 'This account is not linked to an employee record.');
=======
        return self::stream($request, $file->file_path, $file->file_name, true);
    }

    /** Opens a site assessment file: the report, a venue photo or an attachment. */
    public function siteAssessmentFile(Request $request, Project $project, AppointmentOutcomeFile $file): StreamedResponse
    {
        self::ensureAssigned($request, $project);
        $file->loadMissing('outcome.schedule');
        abort_unless((int) $file->outcome->schedule->project_id === (int) $project->project_id, 404);

        return self::stream($request, $file->file_path, $file->file_name, $file->isViewable());
    }

    /** Only the project's own Design Specialist can open it; anyone else gets a 404. */
    public static function ensureAssigned(Request $request, Project $project): Employee
    {
        $employee = Employee::query()->where('user_id', $request->user()->id)->first();
        abort_unless($employee !== null && (int) $project->design_specialist_id === (int) $employee->employee_id, 404);
>>>>>>> 6e7726949847dd7ceaaebb88dfb950450ce110d3

        return $employee;
    }

<<<<<<< HEAD
    /** @return Builder<Project> */
    public static function assignedTo(Employee $employee): Builder
    {
        return Project::query()->where('design_specialist_id', $employee->employee_id);
    }

    public static function ensureAssigned(Request $request, Project $project): void
    {
        abort_unless((int) $project->design_specialist_id === (int) self::employee($request)->employee_id, 403);
    }

    /** The newest submitted version, or null. */
    public static function latest(Project $project): ?DesignProposal
    {
        return $project->designProposals->where('status', DesignProposal::STATUS_SUBMITTED)->sortBy('version_number')->last();
    }

    /**
     * Where the design is, from the designer's point of view.
     *
     * @return array{key: string, label: string, by: string|null, remarks: string|null, at: string|null}
     */
    public static function designState(Project $project): array
    {
        $statusName = $project->status->status_name;
        $d = self::latest($project);
        $project->loadMissing('projectManager', 'serviceRequest.customer');
        $pm = $project->projectManager ? $project->projectManager->full_name.' (Project Manager)' : 'Project Manager';
        $customer = $project->serviceRequest?->customer ? $project->serviceRequest->customer->full_name.' (Customer)' : 'Customer';
        $state = fn (string $key, string $label, ?string $by = null, ?string $remarks = null, $at = null) => compact('key', 'label', 'by', 'remarks') + ['at' => $at?->toIso8601String()];

        if ($statusName !== ProjectStatus::DESIGNING) {
            return $d?->customer_decision === DesignProposal::APPROVED
                ? $state('approved', 'Approved by customer')
                : $state('closed', 'Project is '.strtolower($statusName));
        }

        return match (true) {
            $d === null => $state('new', 'New assignment'),
            $d->pm_review_decision === DesignProposal::REVISION_REQUESTED => $state('revision_pm', 'Revision requested', $pm, $d->pm_remarks, $d->pm_reviewed_at),
            $d->pm_review_decision === DesignProposal::PENDING => $state('pm_review', 'Project Manager review'),
            $d->customer_decision === DesignProposal::REVISION_REQUESTED => $state('revision_customer', 'Customer revision', $customer, $d->customer_remarks, $d->decision_date),
            $d->customer_decision === DesignProposal::PENDING => $state('customer_review', 'Customer review'),
            default => $state('approved', 'Approved by customer'),
        };
    }

    /** True when the designer can submit a (new) version now. */
    public static function canSubmit(Project $project): bool
    {
        return $project->status->status_name === ProjectStatus::DESIGNING
            && ! $project->isOnHold()
            && in_array(self::designState($project)['key'], ['new', 'revision_pm', 'revision_customer'], true);
    }

    /* ---------- page shapes ---------- */

    /** @return array<string, mixed> */
    private static function summary(Project $p): array
=======
    private static function stream(Request $request, string $path, string $name, bool $viewable): StreamedResponse
    {
        abort_unless(Storage::exists($path), 404);

        return $request->boolean('download') || ! $viewable
            ? Storage::download($path, $name)
            : Storage::response($path, $name);
    }

    /** @return array<string, mixed> */
    private static function header(Project $p): array
>>>>>>> 6e7726949847dd7ceaaebb88dfb950450ce110d3
    {
        $r = $p->serviceRequest;

        return [
            'id' => $p->project_id,
            'code' => (string) $p->project_code,
<<<<<<< HEAD
            'name' => $r->isCustom() ? (string) $r->project_title : ($r->eventType?->event_type_name ?? 'Event'),
            'customer' => $r->customer?->full_name ?? 'Customer',
            'eventDate' => $r->start_date->toDateString(),
            'assignedAt' => $p->design_assigned_at?->toIso8601String(),
            'version' => self::latest($p)?->version_number,
            'state' => self::designState($p),
=======
            'title' => CustomerProjectController::titleOf($r),
            'customer' => $r->customer?->full_name ?? '—',
            'requestType' => $r->request_type,
            'startDate' => $r->start_date->toDateString(),
            'endDate' => $r->end_date->toDateString(),
            'startTime' => $r->event_start_time ? substr($r->event_start_time, 0, 5) : null,
            'endTime' => $r->event_end_time ? substr($r->event_end_time, 0, 5) : null,
            'venue' => $r->venue,
            'deadline' => $p->design_deadline?->toDateString(),
            'statusName' => $p->status?->status_name,
            'design' => self::designStatus($p),
        ];
    }

    /**
     * Brief > Request details: the request as agreed at the consultation, the customer's
     * preliminary layout with the initial quotation, and the reference files.
     *
     * @return array<string, mixed>
     */
    private static function requestDetails(Project $p): array
    {
        $p->loadMissing('serviceRequest');
        $r = $p->serviceRequest;
        $r->loadMissing(['customer', 'eventType', 'services.service', 'files', 'preliminaryLayout.theme', 'preliminaryLayout.items.asset']);

        return [
            'request' => RequestController::requestData($r, fn (ServiceRequestFile $f) => "/design-specialist/projects/{$p->project_id}/request-files/{$f->request_file_id}"),
            'layout' => RequestController::layoutOf($r),
        ];
    }

    /**
     * Brief > Consultation: the held consultation and what the Project Manager recorded.
     *
     * @return array<string, mixed>|null null until a consultation is recorded
     */
    private static function consultation(Project $p): ?array
    {
        $held = $p->schedules()
            ->where('schedule_type', ProjectSchedule::TYPE_CONSULTATION)
            ->where('schedule_status', ProjectSchedule::STATUS_COMPLETED)
            ->with('outcome.recordedBy', 'outcome.files')
            ->orderByDesc('start_datetime')
            ->first();

        if ($held === null) {
            return null;
        }

        $file = $held->outcome?->files->firstWhere('file_type', AppointmentOutcomeFile::TYPE_ATTACHMENT);

        $outcome = $held->outcome;
        [$summary, $additional] = PmProjectController::splitNotes($outcome?->notes);

        return [
            'date' => $held->start_datetime->toDateString(),
            'startTime' => $held->start_datetime->format('H:i'),
            'endTime' => $held->end_datetime->format('H:i'),
            'mode' => $held->meeting_mode, // online | face_to_face
            'place' => $held->meeting_place,
            'summary' => trim($summary) === '' ? null : trim($summary),
            'additionalNotes' => $additional === null || trim($additional) === '' ? null : trim($additional),
            'decision' => match ($p->customer_proceed_decision) {
                Project::DECISION_PROCEED => 'Proceed',
                Project::DECISION_HOLD => 'On hold',
                Project::DECISION_CANCELLED => 'Do not proceed',
                default => null,
            },
            'ocularVisitRequired' => $p->ocular_visit_required,
            'recordedBy' => $outcome?->recordedBy?->name ?? 'Project Manager',
            'recordedAt' => ($outcome?->recorded_at ?? $held->end_datetime)->toIso8601String(),
            'notesFile' => $file ? [
                'id' => $file->outcome_file_id,
                'name' => $file->file_name,
                'url' => "/design-specialist/projects/{$p->project_id}/site-assessment/files/{$file->outcome_file_id}",
                'viewable' => $file->isViewable(),
            ] : null,
        ];
    }

    /**
     * Brief > Ocular visit: the site assessment recorded after the visit (findings,
     * report, venue photos and other files).
     *
     * @return array<string, mixed>
     */
    private static function ocularVisit(Project $p): array
    {
        if ($p->ocular_visit_required === false) {
            return ['required' => false, 'visit' => null];
        }

        $visit = $p->schedules()
            ->where('schedule_type', ProjectSchedule::TYPE_OCULAR_VISIT)
            ->where('schedule_status', '!=', ProjectSchedule::STATUS_CANCELLED)
            ->with('outcome.files', 'outcome.recordedBy')
            ->orderByDesc('start_datetime')
            ->first();

        $outcome = $visit?->schedule_status === ProjectSchedule::STATUS_COMPLETED ? $visit->outcome : null;

        if ($outcome === null) {
            return ['required' => true, 'visit' => null, 'bookedFor' => $visit?->start_datetime->toDateString()];
        }

        $file = fn (AppointmentOutcomeFile $f) => [
            'id' => $f->outcome_file_id,
            'name' => $f->file_name,
            'url' => "/design-specialist/projects/{$p->project_id}/site-assessment/files/{$f->outcome_file_id}",
            'viewable' => $f->isViewable(),
        ];

        return [
            'required' => true,
            'visit' => [
                'date' => $visit->start_datetime->toDateString(),
                'findings' => $outcome->notes,
                'report' => ($report = $outcome->files->firstWhere('file_type', AppointmentOutcomeFile::TYPE_REPORT)) ? $file($report) : null,
                'photos' => $outcome->files->where('file_type', AppointmentOutcomeFile::TYPE_PHOTO)->map($file)->values()->all(),
                'attachments' => $outcome->files->where('file_type', AppointmentOutcomeFile::TYPE_ATTACHMENT)->map($file)->values()->all(),
                'recordedBy' => $outcome->recordedBy?->name ?? 'Project Manager',
                'recordedAt' => $outcome->recorded_at?->toIso8601String(),
            ],
>>>>>>> 6e7726949847dd7ceaaebb88dfb950450ce110d3
        ];
    }

    /** @return array<string, mixed> */
<<<<<<< HEAD
    private static function detail(Project $p): array
    {
        $r = $p->serviceRequest;
        $base = "/design-specialist/projects/{$p->project_id}";

        $held = $p->schedules->first(fn (ProjectSchedule $s) => $s->schedule_type === ProjectSchedule::TYPE_CONSULTATION
            && $s->schedule_status === ProjectSchedule::STATUS_COMPLETED);
        [$summary, $additional] = PmProjectController::splitNotes($held?->outcome?->notes);

        $ocular = $p->schedules->first(fn (ProjectSchedule $s) => $s->schedule_type === ProjectSchedule::TYPE_OCULAR_VISIT
            && $s->schedule_status === ProjectSchedule::STATUS_COMPLETED);

        return self::summary($p) + [
            'endDate' => $r->end_date->toDateString(),
            'eventType' => $r->eventType?->event_type_name ?? 'Custom Project',
            'venue' => $r->venue,
            'guests' => $r->guest_count,
            'budget' => PmServiceRequestController::budgetLabel($r),
            'description' => (string) $r->project_description,
            'projectManager' => $p->projectManager?->full_name,
            'services' => $r->services->map(fn ($line) => [
                'name' => $line->service?->service_name ?? 'Service',
                'quantity' => (int) $line->quantity,
            ])->values(),
            'consultation' => $held ? ['summary' => $summary, 'additionalNotes' => $additional] : null,
            'siteAssessment' => $ocular?->outcome ? [
                'findings' => $ocular->outcome->notes,
                'files' => $ocular->outcome->files->map(fn (AppointmentOutcomeFile $f) => [
                    'name' => $f->file_name,
                    'type' => $f->file_type,
                    'url' => "{$base}/site-files/{$f->outcome_file_id}",
                ])->values(),
            ] : null,
            'references' => $r->files->map(fn (ServiceRequestFile $f) => [
                'name' => $f->file_name,
                'url' => "{$base}/request-files/{$f->request_file_id}",
            ])->values(),
            'canSubmit' => self::canSubmit($p),
            'nextVersion' => (int) $p->designProposals->max('version_number') + 1,
            // Every submitted version, newest first, with the reviewers' answers.
            'versions' => $p->designProposals->where('status', DesignProposal::STATUS_SUBMITTED)->sortByDesc('version_number')
                ->map(fn ($d) => [
                    'id' => $d->design_proposal_id,
                    'version' => $d->version_number,
                    'submittedAt' => $d->submitted_at?->toIso8601String(),
                    'externalLink' => $d->external_link,
                    'total' => (float) $d->quotation_amount,
                    'items' => $d->items->map(fn (DesignProposalItem $i) => [
                        'name' => $i->item_name,
                        'description' => $i->description,
                        'quantity' => (int) $i->quantity,
                        'unit' => $i->unit,
                        'unitPrice' => (float) $i->unit_price,
                    ])->values(),
                    'files' => $d->files->map(fn (DesignProposalFile $f) => [
                        'name' => $f->file_name,
                        'category' => $f->file_category,
                        'url' => "{$base}/design-files/{$f->proposal_file_id}",
                    ])->values(),
                    'reviews' => [
                        'pm' => ['decision' => $d->pm_review_decision, 'remarks' => $d->pm_remarks],
                        'customer' => ['decision' => $d->customer_decision, 'remarks' => $d->customer_remarks],
                    ],
                ])->values(),
        ];
    }

    private static function stream(Request $request, string $path, string $name): StreamedResponse
    {
        abort_unless(Storage::exists($path), 404);
        $viewable = in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), DesignProposalFile::VIEWABLE_EXTENSIONS, true);

        return $request->boolean('download') || ! $viewable
            ? Storage::download($path, $name)
            : Storage::response($path, $name);
    }
}
=======
    private static function row(Project $p): array
    {
        $r = $p->serviceRequest;

        return [
            'projectId' => $p->project_id,
            'projectCode' => (string) $p->project_code,
            'title' => $r ? CustomerProjectController::titleOf($r) : 'Project',
            'customer' => $r?->customer?->full_name ?? '—',
            'deadline' => $p->design_deadline?->toDateString(),
            'assignedAt' => $p->design_assigned_at?->toDateString(),
            'design' => self::designStatus($p),
        ];
    }

    /**
     * Where the design stands for the Design Specialist.
     *
     * @return array{key: string, label: string, group: string, next: ?string, needsAction: bool, closedAt: ?string}
     */
    public static function designStatus(Project $p): array
    {
        $make = fn (string $key, string $label, string $group, ?string $next, ?string $closedAt = null) => [
            'key' => $key,
            'label' => $label,
            'group' => $group,
            'next' => $next,
            'needsAction' => $group === 'need',
            'closedAt' => $closedAt,
        ];

        $latest = $p->designProposals
            ->where('status', DesignProposal::STATUS_SUBMITTED)
            ->sortBy('version_number')
            ->last();

        // Approved by the customer: done for the Design Specialist, even if the project later ends.
        if ($latest?->customer_decision === DesignProposal::APPROVED) {
            return $make('approved', 'Approved', 'closed', null, $latest->decision_date?->toDateString());
        }

        // A cancelled (or otherwise closed) project needs nothing more.
        if ($p->status?->is_terminal) {
            return $make('cancelled', (string) $p->status->status_name, 'closed', null, $p->status_changed_at?->toDateString());
        }

        if ($latest === null) {
            return $make('to_design', 'To design', 'need', 'Prepare the design proposal');
        }

        $v = 'v'.$latest->version_number;

        // Returned for revision by whoever reviewed last (the review order is PM → Owner → customer).
        $returnedBy = match (DesignProposal::REVISION_REQUESTED) {
            $latest->customer_decision => 'the customer',
            $latest->owner_review_decision => 'the Owner',
            $latest->pm_review_decision => 'the Project Manager',
            default => null,
        };
        if ($returnedBy !== null) {
            return $make('revision', 'Revision', 'need', "Revision requested by {$returnedBy} · {$v}");
        }

        return match (true) {
            $latest->pm_review_decision === DesignProposal::PENDING => $make('pm_review', 'PM review', 'review', "With the Project Manager for review · {$v}"),
            $latest->owner_review_decision === DesignProposal::PENDING => $make('owner_review', 'Owner review', 'review', "With the Owner for review · {$v}"),
            default => $make('customer_review', 'Customer review', 'review', "With the customer for review · {$v}"),
        };
    }
}
>>>>>>> 6e7726949847dd7ceaaebb88dfb950450ce110d3

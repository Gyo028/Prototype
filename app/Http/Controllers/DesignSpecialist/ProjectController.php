<?php

namespace App\Http\Controllers\DesignSpecialist;

use App\Http\Controllers\Controller;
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
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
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
    public function requestFile(Request $request, Project $project, ServiceRequestFile $file): StreamedResponse
    {
        self::ensureAssigned($request, $project);
        abort_unless((int) $file->service_request_id === (int) $project->service_request_id, 404);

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

        return $employee;
    }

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
    {
        $r = $p->serviceRequest;

        return [
            'id' => $p->project_id,
            'code' => (string) $p->project_code,
            'name' => $r->isCustom() ? (string) $r->project_title : ($r->eventType?->event_type_name ?? 'Event'),
            'customer' => $r->customer?->full_name ?? 'Customer',
            'eventDate' => $r->start_date->toDateString(),
            'assignedAt' => $p->design_assigned_at?->toIso8601String(),
            'version' => self::latest($p)?->version_number,
            'state' => self::designState($p),
        ];
    }

    /** @return array<string, mixed> */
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
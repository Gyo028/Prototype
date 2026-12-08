<?php

namespace App\Http\Controllers\ProjectManager;

use App\Http\Controllers\Controller;
use App\Mail\RequestDecisionMail;
use App\Http\Controllers\Customer\ProjectController as CustomerProjectController;
use App\Http\Controllers\Customer\RequestController as CustomerRequestController;
use App\Models\Employee;
use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestFile;
use App\Models\ServiceRequestService;
use App\Services\ProjectManagerLists;
use App\Services\ProjectNotices;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Project Manager > Service Requests.
 *
 *  - index    every service request, newest first (light rows, see ProjectManagerLists)
 *  - show     one request on its own page
 *  - approve  the request becomes a project (status "Consultation"); remarks optional
 *  - reject   remarks are required
 *  - file     a reference file the customer uploaded
 *
 * The customer sees the decision (and the rejection remarks) on their own request page.
 */
class ServiceRequestController extends Controller
{
    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    public const RELATIONS = ['customer.user', 'eventType', 'services.service', 'files', 'project.projectManager'];

    /** Everything the request page reads, loaded up front so the query count stays fixed. */
    private const SHOW_RELATIONS = [
        'customer.user', 'eventType', 'services.service', 'files', 'project.projectManager',
        'preliminaryLayout.theme', 'preliminaryLayout.items.asset',
    ];

    /** The Service Requests table: one light row per request, newest first (see ProjectManagerLists). */
    public function index(ProjectManagerLists $lists): Response
    {
        return Inertia::render('project-manager/service-requests', ['requests' => $lists->requests()]);
    }

    /**
     * One request, in the same shape as the customer's request page: what was
     * submitted (requestData), the preliminary layout with the initial quotation
     * (layoutOf), who sent it, and the decision once there is one.
     */
    public function show(ServiceRequest $serviceRequest): Response
    {
        return Inertia::render('project-manager/service-request-show', self::pageData($serviceRequest, '/project-manager/service-requests'));
    }

    /**
     * The request page's data. $base is where its files open: "{$base}/{request}/files/{file}"
     * (the Project Manager's, or the Owner's read-only copy).
     *
     * @return array<string, mixed>
     */
    public static function pageData(ServiceRequest $serviceRequest, string $base): array
    {
        $r = $serviceRequest->load(self::SHOW_RELATIONS);
        $customer = $r->customer;
        $project = $r->project;

        return [
            'request' => CustomerRequestController::requestData(
                $r,
                fn (ServiceRequestFile $f) => "{$base}/{$r->service_request_id}/files/{$f->request_file_id}",
            ),
            'layout' => CustomerRequestController::layoutOf($r),
            'customer' => [
                'name' => $customer?->full_name ?? 'Customer',
                'email' => $customer?->user?->email ?? '',
                'phone' => $customer?->contact_number,
            ],
            'submittedAt' => ($r->created_at ?? $r->request_date)->toIso8601String(),
            'decision' => $r->request_status === ServiceRequest::STATUS_PENDING ? null : [
                'status' => $r->request_status,
                'remarks' => $r->pm_remarks,
                // Approvals are recorded on the project (its manager); rejections keep no name.
                'decidedBy' => $project?->projectManager?->full_name,
                'decidedAt' => ($r->reviewed_at ?? $r->updated_at)?->toIso8601String(),
            ],
            'project' => $project === null ? null : ['id' => $project->project_id, 'code' => (string) $project->project_code],
        ];
    }

    /** Saves the approval and turns the request into a project (status "Consultation"). */
    public function approve(Request $request, ServiceRequest $serviceRequest): RedirectResponse
    {
        $data = $request->validate(['remarks' => ['nullable', 'string', 'max:1000']]);

        self::ensurePending($serviceRequest);
        $manager = self::managerFor($request);

        DB::transaction(function () use ($serviceRequest, $manager, $data) {
            $serviceRequest->update([
                'request_status' => ServiceRequest::STATUS_APPROVED,
                'pm_remarks' => self::clean($data['remarks'] ?? null),
                'reviewed_at' => now(),
            ]);

            $project = Project::create([
                'service_request_id' => $serviceRequest->service_request_id,
                'project_manager_id' => $manager->employee_id,
                'current_status_id' => ProjectStatus::idFor(ProjectStatus::CONSULTATION),
            ]);

            // The event date, kept as tentative until the reservation fee is verified (same as the seeders).
            // A standard event that runs past midnight ends on the next day (ServiceRequest::eventSpan).
            $project->schedules()->create([
                'schedule_type' => ProjectSchedule::TYPE_EVENT,
                ...$serviceRequest->eventSpan(),
                'schedule_status' => ProjectSchedule::STATUS_TENTATIVE,
            ]);
        });

        // The customer is emailed the decision.
        self::notifyDecision($serviceRequest->fresh(), true);
        return back();
    }

    /** Saves the rejection; remarks are required. */
    public function reject(Request $request, ServiceRequest $serviceRequest): RedirectResponse
    {
        $data = $request->validate(
            ['remarks' => ['required', 'string', 'max:1000']],
            ['remarks.required' => 'Remarks are required when rejecting a request. Tell the customer why it was rejected.'],
        );

        self::ensurePending($serviceRequest);

        $serviceRequest->update([
            'request_status' => ServiceRequest::STATUS_REJECTED,
            'pm_remarks' => self::clean($data['remarks']),
            'reviewed_at' => now(),
        ]);

        // The customer is emailed the decision.
        self::notifyDecision($serviceRequest->fresh(), false);
        return back();
    }

    /**
     * Emails the customer the decision (RequestDecisionMail). Approved: the new project and
     * a button to book the consultation. Rejected: our team's remarks and a button to send
     * a new request.
     */
    private static function notifyDecision(ServiceRequest $serviceRequest, bool $approved): void
    {
        $serviceRequest->loadMissing(['customer.user', 'eventType', 'project']);
        $custom = $serviceRequest->isCustom();
        $project = $serviceRequest->project;

        $rows = [];
        if ($approved && $project?->project_code) {
            $rows[] = ['Project', (string) $project->project_code];
        }
        $rows[] = ['Request', (string) $serviceRequest->request_code];
        $rows[] = $custom
            ? ['Project title', (string) $serviceRequest->project_title]
            : ['Event', $serviceRequest->eventType?->event_type_name ?? 'Event'];

        if ($custom) {
            $end = $serviceRequest->end_date ?? $serviceRequest->start_date;
            $rows[] = ['Target dates', $serviceRequest->start_date->isSameDay($end)
                ? $serviceRequest->start_date->format('D, M j, Y')
                : $serviceRequest->start_date->format('M j').' to '.$end->format('M j, Y')];
        } else {
            $time = fn (?string $t) => $t ? Carbon::createFromFormat('H:i', substr($t, 0, 5))->format('g:i A') : null;
            $from = $time($serviceRequest->event_start_time);
            $to = $time($serviceRequest->event_end_time);
            $rows[] = ['Date and time', $serviceRequest->start_date->format('D, M j, Y').($from && $to ? " · {$from} to {$to}" : '')];
        }

        $rows[] = ['Venue', (string) $serviceRequest->venue];
        if (! $custom && $serviceRequest->guest_count) {
            $rows[] = ['Guests', number_format((int) $serviceRequest->guest_count)];
        }

        $first = trim((string) $serviceRequest->customer?->first_name);

        ProjectNotices::send($serviceRequest->customer?->user?->email, new RequestDecisionMail(
            approved: $approved,
            firstName: $first !== '' ? $first : 'there',
            requestCode: (string) $serviceRequest->request_code,
            rows: $rows,
            buttonText: $approved ? 'Book my consultation' : 'Send a new request',
            buttonUrl: $approved && $project
                ? route('customer.projects.show', $project)
                : route('customer.new-request'),
            remarks: $approved ? null : $serviceRequest->pm_remarks,
        ));
    }

    /** Shows a reference file in the browser, or downloads it with ?download=1. */
    public function file(Request $request, ServiceRequest $serviceRequest, ServiceRequestFile $file): StreamedResponse
    {
        abort_unless((int) $file->service_request_id === (int) $serviceRequest->service_request_id, 404);
        abort_unless(Storage::exists($file->file_path), 404);

        return $request->boolean('download')
            ? Storage::download($file->file_path, $file->file_name)
            : Storage::response($file->file_path, $file->file_name);
    }

    /* ---------- helpers ---------- */

    /** Only a pending request can be approved or rejected (e.g. two tabs, or a double click). */
    private static function ensurePending(ServiceRequest $serviceRequest): void
    {
        if ($serviceRequest->request_status !== ServiceRequest::STATUS_PENDING) {
            throw ValidationException::withMessages(['remarks' => 'This request was already '.$serviceRequest->request_status.'.']);
        }
    }

    /** The employee record of the logged-in Project Manager (projects.project_manager_id points to employees). */
    private static function managerFor(Request $request): Employee
    {
        $manager = Employee::query()->where('user_id', $request->user()->id)->first();

        if ($manager === null) {
            throw ValidationException::withMessages(['remarks' => 'Your account is not linked to an employee record. Ask the Technical Admin to link it.']);
        }

        return $manager;
    }

    private static function clean(?string $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : $text;
    }

<<<<<<< HEAD
    /** "₱50,000 – ₱100,000", the label the customer picked. */
    public static function budgetLabel(ServiceRequest $r): string
=======
    /** "₱50,000 – ₱100,000", the label the customer picked, or one amount for an exact budget. */
    private static function budgetLabel(ServiceRequest $r): string
>>>>>>> 6e7726949847dd7ceaaebb88dfb950450ce110d3
    {
        if ($r->hasExactBudget()) {
            return '₱'.number_format((float) $r->budget_min);
        }

        foreach (ServiceRequest::BUDGET_RANGES as $label => [$min, $max]) {
            $sameMax = $max === null ? $r->budget_max === null : ($r->budget_max !== null && (float) $r->budget_max === (float) $max);
            if ((float) $r->budget_min === (float) $min && $sameMax) {
                return $label;
            }
        }

        return '₱'.number_format((float) $r->budget_min).($r->budget_max === null ? ' and above' : ' – ₱'.number_format((float) $r->budget_max));
    }

    /**
     * One request in the shape the Project Manager pages expect
     * (resources/js/data/project-manager/project-requests.ts, type ProjectRequest).
     *
     * @return array<string, mixed>
     */
    public static function toArray(ServiceRequest $r): array
    {
        $customer = $r->customer;

        return [
            'id' => $r->service_request_id,
            'code' => (string) $r->request_code,
            'title' => $r->isCustom() ? (string) $r->project_title : ($r->eventType?->event_type_name ?? 'Event'), // the event type only
            'requestType' => $r->request_type,
            'customer' => [
                'name' => $customer?->full_name ?? 'Customer',
                'email' => $customer?->user?->email ?? '',
                'phone' => $customer?->contact_number,
            ],
            'eventType' => $r->eventType?->event_type_name ?? 'Custom Project',
            'eventDate' => $r->start_date->toDateString(),
            'endDate' => $r->end_date->toDateString(),
            // Custom projects have a date range and no times ('').
            'startTime' => $r->event_start_time ? substr($r->event_start_time, 0, 5) : '',
            'endTime' => $r->event_end_time ? substr($r->event_end_time, 0, 5) : '',
            'venue' => $r->venue,
            'venueMap' => $r->venueMapUrl(),
            'venueSetting' => null, // not stored in the database
            'guests' => $r->guest_count,
            'budget' => self::budgetLabel($r),
            'budgetMin' => (float) $r->budget_min,
            'budgetMax' => $r->budget_max === null ? null : (float) $r->budget_max,
            'description' => (string) $r->project_description,
            'services' => $r->services->map(fn (ServiceRequestService $line) => [
                'id' => $line->request_service_id,
                'name' => $line->service?->service_name ?? 'Service',
                'category' => $line->service?->service_category ?? '',
                'price' => (float) $line->unit_price,
                'unit' => $line->service?->pricing_type === 'per_unit' ? (string) $line->service?->unit_type : '',
                'quantity' => (int) $line->quantity,
                'subtotal' => (float) $line->subtotal,
            ])->values(),
            'theme' => null, // not stored in the database
            'assets' => [],
            'files' => $r->files->map(fn (ServiceRequestFile $f) => [
                'id' => $f->request_file_id,
                'name' => $f->file_name,
                'type' => in_array(strtolower(pathinfo($f->file_name, PATHINFO_EXTENSION)), self::IMAGE_EXTENSIONS, true) ? 'image' : 'pdf',
                'url' => "/project-manager/service-requests/{$r->service_request_id}/files/{$f->request_file_id}",
            ])->values(),
            'layoutSnapshotUrl' => null,
            'submittedAt' => $r->created_at?->toIso8601String() ?? $r->request_date->toDateString(),
            'status' => ucfirst($r->request_status),
            'decision' => $r->request_status === ServiceRequest::STATUS_PENDING ? null : [
                'remarks' => $r->pm_remarks,
                // The database keeps who approved (the project's manager), not who rejected.
                'decidedBy' => $r->project?->projectManager?->full_name ?? 'Project Manager',
                'decidedAt' => ($r->reviewed_at ?? $r->updated_at)?->toIso8601String(),
            ],
            'consultation' => null, // filled in on the project page
        ];
    }
}
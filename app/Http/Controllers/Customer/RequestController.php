<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\AppointmentOutcome;
use App\Models\PreliminaryLayoutItem;
use App\Models\ProjectSchedule;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestFile;
use App\Models\ServiceRequestService;
use App\Services\ProjectRecord;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Customer > My Projects > Request Details / Project Details.
 *
 * Everything the customer submitted with a request: the event, venue and
 * budget, the preliminary layout with its initial quotation, the design
 * theme and assets, the description and the reference files. Before approval
 * the page is "Request Details"; once approved it is "Project Details" and
 * links to the project's progress page.
 *
 * The page is view-only: each row shows its key facts, and "Details" opens
 * the full information in a pop-up. Once approved, the project record
 * (ProjectRecord) lists the steps and bills under the request.
 */
class RequestController extends Controller
{
    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    public function show(Request $request, ServiceRequest $serviceRequest, ProjectRecord $record): Response
    {
        self::ensureOwned($request, $serviceRequest);

        $r = $serviceRequest;
        $r->loadMissing('project');
        $project = $r->project;
        // The project's request is this one: no need to load it again.
        $project?->setRelation('serviceRequest', $r);

        // Each value is a function, so it runs only when its prop is sent and loads
        // only what it needs. The project record is deferred: it reads every step
        // and bill, so the request details show first and the record follows right
        // after, with a skeleton until then.
        return Inertia::render('customer/request-show', [
            'request' => fn () => self::requestData($r),
            'layout' => function () use ($r) {
                $r->loadMissing(['preliminaryLayout.theme', 'preliminaryLayout.items.asset']);

                return self::layoutOf($r);
            },
            'project' => $project ? function () use ($project) {
                $project->loadMissing('status');

                return [
                    'id' => $project->project_id,
                    'code' => ProjectController::projectCode($project),
                    'status' => ProjectController::statusOf($project),
                ];
            } : null,
            // The project record: finished, approved and in-progress steps and bills (view-only).
            'record' => $project ? Inertia::defer(fn () => $record->for($project), 'record') : null,
        ]);
    }

    /**
     * The full request on its own page ("View full request" on Project Details):
     * everything that was submitted, read-only, with a print button.
     */
    public function summary(Request $request, ServiceRequest $serviceRequest): Response
    {
        self::ensureOwned($request, $serviceRequest);

        $r = $serviceRequest;
        $r->loadMissing(['preliminaryLayout.theme', 'preliminaryLayout.items.asset']);

        return Inertia::render('customer/request-summary', [
            'request' => self::requestData($r),
            'layout' => self::layoutOf($r),
            'isProject' => $r->project()->exists(),
        ]);
    }

    /**
     * What the customer submitted: the event, venue, budget, services and files.
     * Also used by the Design Specialist's brief, with its own file links ($fileUrl).
     *
     * @param  (callable(ServiceRequestFile): string)|null  $fileUrl
     * @return array<string, mixed>
     */
    public static function requestData(ServiceRequest $r, ?callable $fileUrl = null): array
    {
        $fileUrl ??= fn (ServiceRequestFile $f) => "/customer/requests/{$r->service_request_id}/files/{$f->request_file_id}";

        $r->loadMissing(['eventType', 'services.service', 'files', 'preliminaryLayout']);

        $services = $r->services->map(fn (ServiceRequestService $line) => [
            'name' => $line->service?->service_name ?? 'Service',
            'category' => $line->service?->service_category,
            'quantity' => (int) $line->quantity,
            'unit' => $line->service?->pricing_type === 'per_unit' ? $line->service?->unit_type : null,
            'unitPrice' => (float) $line->unit_price,
            'subtotal' => (float) $line->subtotal,
        ])->values();

        return [
            'id' => $r->service_request_id,
            'code' => ProjectController::requestCode($r),
            'title' => ProjectController::titleOf($r),
            'requestType' => $r->request_type,
            'requestDate' => $r->request_date->toDateString(),
            'requestStatus' => $r->request_status,
            'pmRemarks' => $r->request_status === ServiceRequest::STATUS_REJECTED ? $r->pm_remarks : null,
            'eventType' => $r->eventType?->event_type_name,
            'projectTitle' => $r->project_title,
            'startDate' => $r->start_date->toDateString(),
            'endDate' => $r->end_date->toDateString(),
            'startTime' => $r->event_start_time ? substr($r->event_start_time, 0, 5) : null,
            'endTime' => $r->event_end_time ? substr($r->event_end_time, 0, 5) : null,
            'venue' => $r->venue,
            'venueMap' => $r->venueMapUrl(),
            'guests' => $r->guest_count,
            'budgetMin' => (float) $r->budget_min,
            'budgetMax' => $r->budget_max === null ? null : (float) $r->budget_max,
            'reservationFee' => $r->reservationFee(),
            'reservationFeeBasis' => $r->reservationFeeBasis(),
            'exactBudget' => $r->hasExactBudget(),
            'description' => $r->project_description,
            'services' => $services,
            'servicesTotal' => round($services->sum('subtotal'), 2),
            'files' => $r->files->map(fn (ServiceRequestFile $f) => [
                'id' => $f->request_file_id,
                'name' => $f->file_name,
                'isImage' => in_array(strtolower(pathinfo($f->file_name, PATHINFO_EXTENSION)), self::IMAGE_EXTENSIONS, true),
                'url' => $fileUrl($f),
            ])->values(),
            // Event details changed at the consultation: requested → agreed (null when none changed).
            'changes' => self::changesAtConsultation($r),
        ];
    }

    /**
     * The event details the Project Manager changed when recording the consultation,
     * as {"guests": {"from": "80", "to": "90"}, …}. One query, and only for approved requests.
     *
     * @return array<string, array{from: string, to: string}>|null
     */
    public static function changesAtConsultation(ServiceRequest $r): ?array
    {
        if ($r->request_status !== ServiceRequest::STATUS_APPROVED) {
            return null;
        }

        $json = AppointmentOutcome::query()
            ->join('project_schedules', 'project_schedules.schedule_id', '=', 'appointment_outcomes.schedule_id')
            ->join('projects', 'projects.project_id', '=', 'project_schedules.project_id')
            ->where('projects.service_request_id', $r->service_request_id)
            ->where('project_schedules.schedule_type', ProjectSchedule::TYPE_CONSULTATION)
            ->where('project_schedules.schedule_status', ProjectSchedule::STATUS_COMPLETED)
            ->whereNotNull('appointment_outcomes.request_changes')
            ->value('appointment_outcomes.request_changes');

        $changes = is_string($json) ? json_decode($json, true) : $json;

        return is_array($changes) && $changes !== [] ? $changes : null;
    }

    /**
     * The preliminary layout and the asset part of the initial quotation, with
     * the prices saved when the request was sent. Null for custom projects and
     * for requests sent before layouts were saved.
     *
     * @return array<string, mixed>|null
     */
    public static function layoutOf(ServiceRequest $r): ?array
    {
        $layout = $r->preliminaryLayout;

        if ($layout === null) {
            return null;
        }

        $theme = $layout->theme;
        $items = $layout->items->sortBy('layout_item_id')->map(fn (PreliminaryLayoutItem $item) => [
            'id' => $item->layout_item_id,
            'name' => $item->isCustom() ? (string) $item->custom_item_name : ($item->asset?->asset_name ?? 'Design asset'),
            'category' => $item->isCustom() ? (string) $item->custom_item_category : ($item->asset?->asset_category ?? ''),
            'description' => $item->custom_item_description,
            'isCustom' => $item->isCustom(),
            'isDefault' => $item->is_default,
            'quantity' => $item->quantity,
            // How it was counted, from the asset as it is now (the price itself is the saved one).
            'perGuest' => $item->asset?->isPerGuest() ?? false,
            'guestsPerUnit' => $item->asset?->guests_per_unit,
            'unitPrice' => $item->unit_price === null ? null : (float) $item->unit_price,
            'subtotal' => $item->subtotal === null ? null : (float) $item->subtotal,
        ])->values();

        return [
            'theme' => $theme ? [
                'name' => $theme->theme_name,
                'venue' => $theme->venue,
                'style' => $theme->style,
                'minGuests' => $theme->min_guests,
                'maxGuests' => $theme->max_guests,
            ] : null,
            'items' => $items,
            'assetsTotal' => round($items->sum(fn ($i) => $i['subtotal'] ?? 0), 2),
            'toBePriced' => $items->filter(fn ($i) => $i['unitPrice'] === null)->count(),
            'total' => (float) $layout->total_initial_cost,
        ];
    }

    /** Shows a reference file in the browser, or downloads it with ?download=1. */
    public function file(Request $request, ServiceRequest $serviceRequest, ServiceRequestFile $file): StreamedResponse
    {
        self::ensureOwned($request, $serviceRequest);

        abort_unless((int) $file->service_request_id === (int) $serviceRequest->service_request_id, 404);
        abort_unless(Storage::exists($file->file_path), 404);

        return $request->boolean('download')
            ? Storage::download($file->file_path, $file->file_name)
            : Storage::response($file->file_path, $file->file_name);
    }

    /** Requests belong to the customer who sent them; anyone else gets a 404. */
    public static function ensureOwned(Request $request, ServiceRequest $serviceRequest): void
    {
        // Loads the customer onto the request (the page title uses their first name).
        $ownerUserId = $serviceRequest->loadMissing('customer')->customer?->user_id;

        abort_unless($ownerUserId !== null && (int) $ownerUserId === (int) $request->user()->id, 404);
    }
}

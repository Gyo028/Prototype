<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Customer\ProjectController as CustomerProjectController;
use App\Models\AppointmentOutcomeFile;
use App\Models\DesignProposalFile;
use App\Models\ProjectSchedule;
use App\Services\WorkOrders;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The project files page linked from a work order email. Heads have no accounts, so the
 * page and every file on it are signed links (no sign-in) that stop working a week after
 * the event. It lists the approved design and its items and, for installation, the site
 * assessment report and venue photos, plus the work order and instructions files.
 */
class WorkOrderFilesController extends Controller
{
    public function show(WorkOrders $orders, ProjectSchedule $schedule): View
    {
        abort_unless(isset(WorkOrders::PHASES[$schedule->schedule_type]), 404);
        $schedule->load(['assignedEmployee', 'project.serviceRequest.customer', 'project.serviceRequest.eventType']);
        $project = $schedule->project;
        $replaced = $schedule->schedule_status === ProjectSchedule::STATUS_CANCELLED;
        $design = $replaced ? null : $orders->approvedDesign($project);

        $links = fn (string $kind, ?int $id = null): array => ['url' => $orders->fileUrl($schedule, $kind, $id), 'download' => $orders->fileUrl($schedule, $kind, $id, true)];
        $label = fn (DesignProposalFile $f) => match ($f->file_category) {
            DesignProposalFile::CATEGORY_2D => '2D design',
            DesignProposalFile::CATEGORY_3D => '3D visualization',
            default => 'Design file',
        };

        return view('work-orders.files', [
            'code' => WorkOrders::code($project, $schedule->schedule_type),
            'phase' => WorkOrders::PHASES[$schedule->schedule_type]['title'],
            'title' => CustomerProjectController::titleOf($project->serviceRequest),
            'head' => $schedule->assignedEmployee?->full_name,
            'dates' => $schedule->schedule_type === ProjectSchedule::TYPE_FABRICATION
                ? 'Due by '.$schedule->end_datetime->format('M j, Y')
                : $schedule->start_datetime->format('M j').' – '.$schedule->end_datetime->format('M j, Y'),
            'venue' => (string) $project->serviceRequest->venue,
            'until' => $orders->linkExpiry($project)->format('M j, Y'),
            'replaced' => $replaced,
            'workOrder' => $replaced ? [] : array_values(array_filter([
                $schedule->work_order_pdf_path ? ['label' => 'Work order', 'name' => WorkOrders::code($project, $schedule->schedule_type).'.pdf'] + $links('order') : null,
                $schedule->instructions_file_path ? ['label' => 'Instructions', 'name' => $schedule->instructions_file_name] + $links('instructions') : null,
            ])),
            'design' => $design ? [
                'version' => $design->version_number,
                'files' => $design->files->map(fn (DesignProposalFile $f) => ['label' => $label($f), 'name' => $f->file_name] + $links('design', $f->proposal_file_id))->values()->all(),
                'link' => $design->external_link,
                'items' => $design->items->where('section', '!=', 'logistics')->sortBy('sort_order')->map(fn ($i) => ['name' => $i->item_name, 'quantity' => (int) $i->quantity, 'unit' => $i->unit])->values()->all(),
            ] : null,
            'site' => $replaced ? [] : $orders->siteFiles($schedule)->map(fn (AppointmentOutcomeFile $f) => [
                'label' => $f->file_type === AppointmentOutcomeFile::TYPE_REPORT ? 'Site assessment report' : 'Venue photo',
                'name' => $f->file_name,
            ] + $links('site', $f->outcome_file_id))->all(),
        ]);
    }

    /** One file from the page: order | instructions | design/{id} | site/{id}. Add ?download=1 to download it. */
    public function file(Request $request, WorkOrders $orders, ProjectSchedule $schedule, string $kind, ?int $id = null): StreamedResponse
    {
        abort_unless(isset(WorkOrders::PHASES[$schedule->schedule_type]), 404);
        abort_if($schedule->schedule_status === ProjectSchedule::STATUS_CANCELLED, 404);

        [$path, $name] = match ($kind) {
            'order' => [$schedule->work_order_pdf_path, WorkOrders::code($schedule->project, $schedule->schedule_type).'.pdf'],
            'instructions' => [$schedule->instructions_file_path, $schedule->instructions_file_name],
            'design' => (function () use ($orders, $schedule, $id) {
                $file = $orders->approvedDesign($schedule->project)?->files->firstWhere('proposal_file_id', $id);

                return [$file?->file_path, $file?->file_name];
            })(),
            'site' => (function () use ($orders, $schedule, $id) {
                $file = $orders->siteFiles($schedule)->firstWhere('outcome_file_id', $id);

                return [$file?->file_path, $file?->file_name];
            })(),
            default => [null, null],
        };

        abort_unless($path && Storage::exists($path), 404);
        $viewable = in_array(strtolower(pathinfo((string) $name, PATHINFO_EXTENSION)), ['pdf', 'jpg', 'jpeg', 'png', 'webp'], true);

        return $request->boolean('download') || ! $viewable
            ? Storage::download($path, (string) $name)
            : Storage::response($path, (string) $name);
    }
}

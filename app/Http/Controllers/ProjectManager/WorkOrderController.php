<?php

namespace App\Http\Controllers\ProjectManager;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;
use App\Services\ExecutionSchedules;
use App\Services\WorkOrders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Project Manager > Projects > a stage's work order. It is emailed when the stage is
 * scheduled or rescheduled (ExecutionScheduleController); here it can be sent again
 * (after a mail problem, or a corrected Head email), and its files opened.
 */
class WorkOrderController extends Controller
{
    /** Sends the stage's current work order again. */
    public function send(Project $project, string $phase, ExecutionSchedules $execution, WorkOrders $orders): RedirectResponse
    {
        abort_unless(isset(ExecutionScheduleController::PHASES[$phase]), 404);
        $project->loadMissing('status');
        $title = ExecutionScheduleController::PHASES[$phase]['title'];

        if (in_array($project->status->status_name, [ProjectStatus::COMPLETED, ProjectStatus::CANCELLED], true)) {
            throw ValidationException::withMessages(['workOrder' => 'This project is '.strtolower($project->status->status_name).'.']);
        }

        $schedule = $execution->current($project, $phase);
        if ($schedule === null) {
            throw ValidationException::withMessages(['workOrder' => "Save the {$title} schedule first."]);
        }
        if ($schedule->schedule_status === ProjectSchedule::STATUS_COMPLETED) {
            throw ValidationException::withMessages(['workOrder' => "{$title} is already done."]);
        }

        try {
            $orders->send($schedule);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['workOrder' => $e->getMessage()]);
        }

        return back();
    }

    /** Opens the work order PDF or the instructions file (add ?download=1 to download it). */
    public function file(Request $request, Project $project, ProjectSchedule $schedule, string $file): StreamedResponse
    {
        abort_unless((int) $schedule->project_id === (int) $project->project_id, 404);
        abort_unless(isset(ExecutionScheduleController::PHASES[$schedule->schedule_type]), 404);

        [$path, $name] = $file === 'pdf'
            ? [$schedule->work_order_pdf_path, WorkOrders::code($project, $schedule->schedule_type).'.pdf']
            : [$schedule->instructions_file_path, (string) $schedule->instructions_file_name];
        abort_unless($path && Storage::exists($path), 404);

        $viewable = strtolower(pathinfo($name, PATHINFO_EXTENSION)) === 'pdf';

        return $request->boolean('download') || ! $viewable
            ? Storage::download($path, $name)
            : Storage::response($path, $name);
    }
}

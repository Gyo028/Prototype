<?php

namespace App\Http\Controllers\ProjectManager;

use App\Http\Controllers\Controller;
use App\Models\AppointmentOutcomeFile;
use App\Models\Billing;
use App\Models\DesignProposal;
use App\Models\Employee;
use App\Models\Payment;
use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;
use App\Services\ConsultationScheduler;
use App\Services\DesignDeadlines;
use App\Services\ProjectNotices;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Project Manager > Projects > Proposal > Design Specialist.
 *
 * Assigning: the Design Specialist and the proposal deadline are both required, and only
 * once the consultation, the reservation fee and (when needed) the site assessment are
 * done. The project moves to Designing and the designer is emailed. The designer stays
 * on the project; there is no reassigning.
 *
 * The deadline can be changed while the designer owes a version (DesignDeadlines).
 */
class DesignAssignmentController extends Controller
{
    public function update(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate(
            ['specialistId' => ['required', 'integer'], 'deadline' => ['required', 'string']],
            ['specialistId.required' => 'Select a Design Specialist.', 'deadline.required' => 'Pick the proposal deadline.'],
        );

        $project->loadMissing('status', 'serviceRequest', 'billings.payments', 'schedules.outcome.files');

        if ($project->design_specialist_id !== null) {
            throw ValidationException::withMessages(['specialistId' => 'A Design Specialist is already assigned to this project.']);
        }

        if ($missing = self::missingInformation($project)) {
            throw ValidationException::withMessages(['project' => 'The project information is incomplete: '.$missing]);
        }

        $specialist = self::specialists()->whereKey($data['specialistId'])->first();
        if ($specialist === null) {
            throw ValidationException::withMessages(['specialistId' => 'Select an active Design Specialist.']);
        }

        if ($problem = DesignDeadlines::problem($project, $data['deadline'], revision: false)) {
            throw ValidationException::withMessages(['deadline' => $problem]);
        }

        $project->update([
            'design_specialist_id' => $specialist->employee_id,
            'design_assigned_at' => Carbon::now(ConsultationScheduler::TIMEZONE),
            'design_deadline' => $data['deadline'],
            'current_status_id' => ProjectStatus::idFor(ProjectStatus::DESIGNING),
        ]);

        ProjectNotices::designerAssigned($project->fresh());

        return back();
    }

    /** Changes the deadline of the version the designer is working on. */
    public function deadline(Request $request, Project $project): RedirectResponse
    {
        $data = $request->validate(['deadline' => ['required', 'string']], ['deadline.required' => 'Pick the new deadline.']);

        if (! DesignDeadlines::designerWorking($project)) {
            throw ValidationException::withMessages(['deadline' => 'The Design Specialist is not working on a version right now.']);
        }

        $revision = $project->designProposals()->where('status', DesignProposal::STATUS_SUBMITTED)->exists();
        if ($problem = DesignDeadlines::problem($project, $data['deadline'], $revision)) {
            throw ValidationException::withMessages(['deadline' => $problem]);
        }

        $project->update(['design_deadline' => $data['deadline']]);
        ProjectNotices::designDeadlineSet($project->fresh());

        return back();
    }

    /** Active employees whose position is Design Specialist. */
    public static function specialists(): Builder
    {
        return Employee::query()
            ->where('employee_status', Employee::STATUS_ACTIVE)
            ->whereHas('position', fn (Builder $q) => $q->where('position_name', 'Design Specialist'));
    }

    /** What is still missing before a designer can be assigned, or null when complete. */
    public static function missingInformation(Project $project): ?string
    {
        $status = $project->status->status_name;

        if (! in_array($status, [ProjectStatus::BOOKED, ProjectStatus::SITE_ASSESSMENT], true)) {
            return $status === ProjectStatus::CONSULTATION
                ? 'the consultation and the reservation fee come first.'
                : 'the project is '.strtolower($status).'.';
        }

        if ($project->customer_proceed_decision !== Project::DECISION_PROCEED) {
            return 'the customer has not decided to proceed.';
        }

        $fee = $project->billings->firstWhere('billing_type', Billing::TYPE_RESERVATION_FEE);
        if ($fee === null || ($fee->status !== Billing::STATUS_PAID && ! $fee->payments->contains('status', Payment::STATUS_VERIFIED))) {
            return 'the reservation fee is not paid yet.';
        }

        if ($project->ocular_visit_required === true) {
            $held = $project->schedules->first(fn (ProjectSchedule $s) => $s->schedule_type === ProjectSchedule::TYPE_OCULAR_VISIT
                && $s->schedule_status === ProjectSchedule::STATUS_COMPLETED);
            $hasReport = $held?->outcome?->files->contains('file_type', AppointmentOutcomeFile::TYPE_REPORT) ?? false;

            if (! $hasReport) {
                return 'record the site assessment first.';
            }
        }

        return null;
    }
}

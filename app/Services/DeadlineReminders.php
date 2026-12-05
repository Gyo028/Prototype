<?php

namespace App\Services;

use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;
use Illuminate\Support\Carbon;

/**
 * Automated deadline reminders, emailed 2 days before the deadline. Runs once a day
 * (routes/console.php), so each deadline gets one reminder:
 *  - the Fabrication / Installation Head of every open phase whose target completion
 *    date is 2 days away (a rescheduled phase is a new schedule with its own reminder);
 *  - the Design Specialist whose next proposal version is due in 2 days.
 */
class DeadlineReminders
{
    public const DAYS_BEFORE = 2;

    /** Sends today's reminders and returns how many were sent. */
    public function send(): int
    {
        $due = Carbon::now(ConsultationScheduler::TIMEZONE)->addDays(self::DAYS_BEFORE)->toDateString();

        $schedules = ProjectSchedule::query()
            ->whereIn('schedule_type', [ProjectSchedule::TYPE_FABRICATION, ProjectSchedule::TYPE_INSTALLATION])
            ->whereIn('schedule_status', ProjectSchedule::ACTIVE_STATUSES)
            ->whereNotNull('assigned_employee_id')
            ->whereDate('end_datetime', $due)
            ->whereHas('project.status', fn ($q) => $q->whereNotIn('status_name', [ProjectStatus::COMPLETED, ProjectStatus::CANCELLED]))
            ->with(['assignedEmployee', 'project'])
            ->get();

        $sent = 0;
        foreach ($schedules as $schedule) {
            if (ProjectNotices::deadlineReminder($schedule)) {
                $sent++;
            }
        }

        return $sent + $this->designDeadlines($due);
    }

    /** Reminds each Design Specialist whose next version is due on that day. */
    private function designDeadlines(string $due): int
    {
        $projects = Project::query()
            ->where('current_status_id', ProjectStatus::idFor(ProjectStatus::DESIGNING))
            ->whereNotNull('design_specialist_id')
            ->whereDate('design_deadline', $due)
            ->with([
                'status',
                'designSpecialist.user',
                'designProposals:design_proposal_id,project_id,version_number,status,pm_review_decision,owner_review_decision,customer_decision',
            ])
            ->get();

        $sent = 0;
        foreach ($projects as $project) {
            if (DesignDeadlines::designerWorking($project) && ProjectNotices::designDeadlineReminder($project)) {
                $sent++;
            }
        }

        return $sent;
    }
}

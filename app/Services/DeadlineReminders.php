<?php

namespace App\Services;

use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;
use Illuminate\Support\Carbon;

/**
 * Capstone Scope #11: outside employees get automated email "deadline reminders".
 * Decided by the leader (Nov 30): automated, 2 days before the deadline.
 *
 * Runs once a day (routes/console.php). It emails the Fabrication / Installation Head
 * of every open phase whose target completion date is exactly 2 days away, so each
 * phase gets one reminder. A rescheduled phase is a new schedule, so its new date
 * gets its own reminder.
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

        return $sent;
    }
}
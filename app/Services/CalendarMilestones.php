<?php

namespace App\Services;

use App\Http\Controllers\Customer\ProjectController as CustomerProjectController;
use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;
use Illuminate\Support\Carbon;

/**
 * The milestone dates the Project Manager's and the Owner's calendars show: every
 * project's event, consultation, ocular visit, fabrication and installation. Bookings
 * that were cancelled or moved are left out, and so are cancelled projects.
 *
 * Only the requested month (and the days around it that its grid shows) is loaded.
 */
class CalendarMilestones
{
    public const TYPES = [
        ProjectSchedule::TYPE_EVENT => 'event',
        ProjectSchedule::TYPE_CONSULTATION => 'consultation',
        ProjectSchedule::TYPE_OCULAR_VISIT => 'ocular',
        ProjectSchedule::TYPE_FABRICATION => 'fabrication',
        ProjectSchedule::TYPE_INSTALLATION => 'installation',
    ];

    /** 'YYYY-MM' from the query string, or this month. */
    public static function month(?string $month): Carbon
    {
        $now = Carbon::now(AppointmentScheduler::TIMEZONE);

        return $month !== null && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)
            ? Carbon::createFromFormat('Y-m-d', "{$month}-01", AppointmentScheduler::TIMEZONE)->startOfDay()
            : $now->copy()->startOfMonth()->startOfDay();
    }

    /**
     * The milestones that touch the month's grid (the month, plus up to two weeks around it).
     *
     * @return list<array{id: int, projectId: int, code: string, title: string, type: string, startDate: string, endDate: string, time: string|null}>
     */
    public function forMonth(Carbon $month): array
    {
        $from = $month->copy()->subDays(7)->toDateString().' 00:00:00';
        $to = $month->copy()->endOfMonth()->addDays(14)->toDateString().' 23:59:59';

        return ProjectSchedule::query()
            ->select(['schedule_id', 'project_id', 'schedule_type', 'schedule_status', 'start_datetime', 'end_datetime'])
            ->whereIn('schedule_type', array_keys(self::TYPES))
            ->where('schedule_status', '!=', ProjectSchedule::STATUS_CANCELLED)
            ->where('start_datetime', '<=', $to)
            ->where('end_datetime', '>=', $from)
            ->whereHas('project', fn ($q) => $q->where('current_status_id', '!=', ProjectStatus::idFor(ProjectStatus::CANCELLED)))
            ->with([
                'project:project_id,project_code,service_request_id',
                'project.serviceRequest:service_request_id,event_type_id,request_type,project_title',
                'project.serviceRequest.eventType:event_type_id,event_type_name',
            ])
            ->orderBy('start_datetime')
            ->get()
            ->map(function (ProjectSchedule $s) {
                $type = self::TYPES[$s->schedule_type];
                // Appointments have a time; the event and the work phases span whole days.
                $timed = in_array($type, ['consultation', 'ocular'], true);

                return [
                    'id' => $s->schedule_id,
                    'projectId' => $s->project_id,
                    'code' => (string) $s->project->project_code,
                    'title' => CustomerProjectController::titleOf($s->project->serviceRequest),
                    'type' => $type,
                    'startDate' => $s->start_datetime->toDateString(),
                    'endDate' => $s->end_datetime->toDateString(),
                    'time' => $timed ? $s->start_datetime->format('H:i') : null,
                ];
            })
            ->values()
            ->all();
    }
}

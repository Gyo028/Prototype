<?php

namespace App\Services;

use App\Models\Billing;
use App\Models\Contract;
use App\Models\EventDateChange;
use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Moving a project's event to a later date, for causes beyond either party's control
 * (a typhoon, government restrictions, the venue closing). The Project Manager agrees the
 * new date with the customer, then records it here with the reason.
 *
 *  - Allowed from after the consultation until the end of the event's last day (a typhoon
 *    on the day itself), and only to a later date. A day that already has config('scheduling.events_per_day') other events
 *    can't be picked.
 *  - Updates the request's dates (and times), the event on the calendar and the final bill's
 *    due date. An unsigned contract is reissued with the new date; a signed one stays as it
 *    is, and this record is kept with it.
 *  - An installation scheduled for the old date is flagged "Reschedule needed" until the
 *    Project Manager reschedules it. Fabrication always fits a later event.
 */
class EventDates
{
    public const REASON_MAX = 500;

    /** The statuses an event can be moved (or the project cancelled) in. */
    public const MOVABLE = [ProjectStatus::BOOKED, ProjectStatus::SITE_ASSESSMENT, ProjectStatus::DESIGNING, ProjectStatus::CONTRACT, ProjectStatus::FABRICATING, ProjectStatus::INSTALLING];

    public function __construct(private Contracts $contracts) {}

    public static function perDay(): int
    {
        return max(1, (int) config('scheduling.events_per_day', 3));
    }

    /**
     * Why the event can't be moved, or the project cancelled, now; null while it can. Both
     * are open from after the consultation until the end of the event's last day, and
     * close once the project is completed or cancelled.
     */
    public function blockedReason(Project $project): ?string
    {
        $project->loadMissing(['status', 'serviceRequest']);
        $status = $project->status->status_name;

        if (in_array($status, [ProjectStatus::COMPLETED, ProjectStatus::CANCELLED], true)) {
            return 'This project is already '.strtolower($status).'.';
        }

        if (! in_array($status, self::MOVABLE, true)) {
            return 'This is available after the consultation.';
        }

        $request = $project->serviceRequest;
        if ($this->today()->gt(($request->end_date ?? $request->start_date)->toDateString())) {
            return 'The event has passed.';
        }

        return null;
    }

    /**
     * How many other events each day has, from the day after the event to a year later, for
     * the date picker. Only days with at least one event are listed.
     *
     * @return array{perDay: int, earliest: string, latest: string, days: array<string, int>}
     */
    public function calendar(Project $project): array
    {
        $project->loadMissing('serviceRequest');
        $from = Carbon::parse($project->serviceRequest->start_date->toDateString())->addDay();
        $to = $from->copy()->addYear();

        return [
            'perDay' => self::perDay(),
            'earliest' => $from->toDateString(),
            'latest' => $to->toDateString(),
            // Standard events, which fill a day.
            'days' => $this->otherEvents($project, $from, $to),
            // Custom projects' target days: shown to the Project Manager, never blocking.
            'customDays' => self::eventsPerDay($from, $to, $project->project_id, ServiceRequest::TYPE_CUSTOM),
            // A custom project's dates are a target, so moving one is never blocked by a full day.
            'blocks' => ! $project->serviceRequest->isCustom(),
        ];
    }

    /**
     * Moves the event. $start and $end are dates (Y-m-d); the times stay unless given
     * (standard requests). Returns the record of the move.
     */
    public function move(Project $project, string $start, string $end, ?string $startTime, ?string $endTime, string $reason, ?User $by): EventDateChange
    {
        if ($blocked = $this->blockedReason($project)) {
            throw ValidationException::withMessages(['date' => $blocked]);
        }

        $request = $project->serviceRequest;
        $oldStart = $request->start_date->toDateString();
        $oldEnd = ($request->end_date ?? $request->start_date)->toDateString();

        if ($start <= $oldStart) {
            throw ValidationException::withMessages(['date' => 'Pick a date after the current event date.']);
        }

        // Only a standard event needs a day with room; a custom project's dates are a target.
        $full = $request->isCustom() ? collect() : collect($this->otherEvents($project, Carbon::parse($start), Carbon::parse($end)))
            ->filter(fn (int $count) => $count >= self::perDay())
            ->keys();
        if ($full->isNotEmpty()) {
            throw ValidationException::withMessages(['date' => Carbon::parse($full->first())->format('M j, Y').' is fully booked. Pick another date.']);
        }

        return DB::transaction(function () use ($project, $request, $start, $end, $startTime, $endTime, $reason, $by, $oldStart, $oldEnd) {
            $times = $request->isCustom() ? [] : array_filter([
                'event_start_time' => $startTime ? $startTime.':00' : null,
                'event_end_time' => $endTime ? $endTime.':00' : null,
            ]);
            $request->update(['start_date' => $start, 'end_date' => $end] + $times);
            $request->refresh();

            $project->eventSchedule()->update($request->eventSpan());

            // The final bill is due by the (new) event day.
            $project->billings()
                ->where('billing_type', Billing::TYPE_FINAL_BILLING)
                ->update(['due_date' => $end]);
            $project->billings()
                ->where('billing_type', Billing::TYPE_FINAL_BILLING)
                ->where('status', Billing::STATUS_OVERDUE)
                ->update(['status' => Billing::STATUS_ISSUED]);

            // An installation set for the old date needs new days.
            $project->schedules()
                ->where('schedule_type', ProjectSchedule::TYPE_INSTALLATION)
                ->whereIn('schedule_status', ProjectSchedule::ACTIVE_STATUSES)
                ->update(['needs_reschedule' => true]);

            $change = $project->eventDateChanges()->create([
                'old_start_date' => $oldStart,
                'old_end_date' => $oldEnd,
                'new_start_date' => $start,
                'new_end_date' => $end,
                'reason' => trim($reason),
                'changed_by' => $by?->id,
                'changed_at' => Carbon::now(ConsultationScheduler::TIMEZONE),
            ]);

            // An unsigned contract shows the new date; a signed one stays, with this record.
            $current = $this->contracts->current($project->unsetRelation('contracts'));
            if ($current?->status === Contract::STATUS_ISSUED) {
                $this->contracts->reissue($current, 'Event moved to '.EventDateChange::range($change->new_start_date, $change->new_end_date).': '.trim($reason));
            }

            return $change;
        });
    }

    /**
     * Other active events per day between two dates (each day of a multi-day event counts).
     *
     * @return array<string, int>
     */
    private function otherEvents(Project $project, Carbon $from, Carbon $to): array
    {
        return self::eventsPerDay($from, $to, $project->project_id);
    }

    /**
     * How many events of one request type each day has between two dates, leaving one project
     * out (the one being moved). Only days with at least one event are listed.
     *
     * Standard events fill a day (the default). A custom project's dates are only a target:
     * they never block a day, and the Project Manager sees them (TYPE_CUSTOM) to decide.
     *
     * Every approved project of that type counts: its event on the calendar, tentative or
     * confirmed, while the project is not cancelled. Each day of a multi-day custom project
     * counts. An event that runs past midnight counts only on the day it starts: a calendar
     * entry that ends by 2:00 AM ends on the day before.
     *
     * @return array<string, int>
     */
    public static function eventsPerDay(Carbon $from, Carbon $to, ?int $exceptProjectId = null, string $type = ServiceRequest::TYPE_STANDARD): array
    {
        $first = $from->toDateString();
        $last = $to->toDateString();

        $events = ProjectSchedule::query()
            ->select(['schedule_id', 'start_datetime', 'end_datetime'])
            ->where('schedule_type', ProjectSchedule::TYPE_EVENT)
            ->whereIn('schedule_status', ProjectSchedule::ACTIVE_STATUSES)
            ->when($exceptProjectId, fn ($q) => $q->where('project_id', '!=', $exceptProjectId))
            ->whereHas('project', fn ($q) => $q
                ->whereNotIn('current_status_id', [ProjectStatus::idFor(ProjectStatus::CANCELLED)])
                ->whereHas('serviceRequest', fn ($r) => $r->where('request_type', $type)))
            ->where('start_datetime', '<=', $last.' 23:59:59')
            ->where('end_datetime', '>=', $first.' 00:00:00')
            ->get();

        $days = [];
        foreach ($events as $event) {
            $startDay = $event->start_datetime->toDateString();
            // Ends by 2:00 AM: the night before was its last day.
            $endDay = $event->end_datetime->copy()->subHours(2)->subSecond()->toDateString();
            $endDay = max($endDay, $startDay);

            for ($d = Carbon::parse(max($startDay, $first)); $d->toDateString() <= min($endDay, $last); $d = $d->addDay()) {
                $days[$d->toDateString()] = ($days[$d->toDateString()] ?? 0) + 1;
            }
        }
        ksort($days);

        return $days;
    }

    /**
     * The days between two dates that already have the most standard events a day can take.
     *
     * @return list<string>
     */
    public static function fullDays(Carbon $from, Carbon $to): array
    {
        return array_keys(array_filter(self::eventsPerDay($from, $to), fn (int $count) => $count >= self::perDay()));
    }

    private function today(): Carbon
    {
        return Carbon::now(ConsultationScheduler::TIMEZONE)->startOfDay();
    }
}

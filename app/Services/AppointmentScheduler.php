<?php

namespace App\Services;

use App\Models\Project;
use App\Models\ProjectSchedule;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Booking rules shared by the appointments the customer books themselves:
 * the consultation and the ocular visit.
 *
 *  - Monday to Saturday, from 9:00 AM; every slot ends by 5:00 PM (the ocular visit:
 *    9:00 PM, with travel time between visits, TRAVEL_MINUTES). Closed on the
 *    general holidays (Holidays).
 *  - A booking window per appointment (earliestDate(), latestDate()): by default at least
 *    7 days from today and before the event date; the consultation and the ocular visit
 *    each have their own booking window.
 *  - A slot is taken when an active appointment of the same type overlaps it: the
 *    consultations are held by the Project Managers and the ocular visits by one site
 *    team, so the two never block each other (scopeBusy(): any project here, the same
 *    Project Manager's projects for the consultation).
 *  - Booked = confirmed right away (no Project Manager approval).
 *  - The customer can change a booking, with a reason, until the day before it.
 *
 * Each subclass sets TYPE, NOUN and SLOT_MINUTES, and says when a booking is allowed.
 * Dates are worked out in Manila time, whatever the app's timezone is.
 */
abstract class AppointmentScheduler
{
    public const TIMEZONE = 'Asia/Manila';

    public const LEAD_DAYS = 7;

    public const FIRST_HOUR = 9;

    /** Every slot ends by this hour. */
    public const CLOSING_HOUR = 17;

    /**
     * Minutes kept free before and after each booking (travel between venues). A slot
     * closer than this to another booking is taken too.
     */
    public const TRAVEL_MINUTES = 0;

    /** The customer can change the booking until this many days before it. */
    public const CHANGE_CUTOFF_DAYS = 1;

    /** How far ahead the calendar offers slots when the event is far away. */
    public const MAX_WINDOW_DAYS = 120;

    /** The project_schedules.schedule_type this scheduler books. */
    public const TYPE = '';

    /** How the appointment is named in messages, e.g. "consultation". */
    public const NOUN = '';

    public const SLOT_MINUTES = 60;

    /** Why a new appointment can't be booked, or null when it can. */
    abstract public function bookingBlockedReason(Project $project): ?string;

    public function today(): Carbon
    {
        return Carbon::now(self::TIMEZONE)->startOfDay();
    }

    /** The first day the appointment can be on. The project is optional here; subclasses may use it. */
    public function earliestDate(?Project $project = null): Carbon
    {
        return $this->today()->addDays(static::LEAD_DAYS);
    }

    /** The last day the appointment can be on: the day before the event starts. */
    public function latestDate(Project $project): Carbon
    {
        $eventStart = Carbon::parse($project->serviceRequest->start_date->toDateString(), self::TIMEZONE);
        $windowEnd = $this->earliestDate($project)->addDays(self::MAX_WINDOW_DAYS);

        return $eventStart->subDay()->min($windowEnd);
    }

    /** Shown for a day before earliestDate(). */
    protected function tooEarlyMessage(Project $project): string
    {
        return 'Please book at least '.static::LEAD_DAYS.' days ahead.';
    }

    /** Shown for a day after latestDate(). */
    protected function tooLateMessage(Project $project): string
    {
        return 'The '.static::NOUN.' must be before your event date.';
    }

    /**
     * Narrows the bookings that take a slot. Here: every active appointment of this type,
     * of any project. ConsultationScheduler keeps only its Project Manager's.
     *
     * @param  Builder<ProjectSchedule>  $query
     */
    protected function scopeBusy(Builder $query, Project $project): void {}

    /** Start times offered each open day, e.g. ['09:00', '10:00', ... '16:00'] for 1-hour slots. */
    public function slotTimes(): array
    {
        $times = [];

        for ($minute = self::FIRST_HOUR * 60; $minute + static::SLOT_MINUTES <= static::CLOSING_HOUR * 60; $minute += static::SLOT_MINUTES) {
            $times[] = sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60);
        }

        return $times;
    }

    /** The project's active (booked, not yet held) appointment of this type, if any. */
    public function current(Project $project): ?ProjectSchedule
    {
        return $project->schedules()
            ->where('schedule_type', static::TYPE)
            ->whereIn('schedule_status', ProjectSchedule::ACTIVE_STATUSES)
            ->latest('start_datetime')
            ->first();
    }

    /** The appointment that took place, if any. */
    public function held(Project $project): ?ProjectSchedule
    {
        return $project->schedules()
            ->where('schedule_type', static::TYPE)
            ->where('schedule_status', ProjectSchedule::STATUS_COMPLETED)
            ->latest('start_datetime')
            ->first();
    }

    /** Why the booked appointment can't be changed, or null when it can. */
    public function changeBlockedReason(Project $project, ?ProjectSchedule $schedule): ?string
    {
        if ($schedule === null) {
            return 'There is no booked '.static::NOUN.' to change.';
        }

        $deadline = Carbon::parse($schedule->start_datetime->toDateString(), self::TIMEZONE)->subDays(self::CHANGE_CUTOFF_DAYS);

        if ($this->today()->gt($deadline)) {
            return 'Changes close 1 day before the appointment. Please contact us.';
        }

        return null;
    }

    /** Why this date and time can't be booked, or null when it can. */
    public function slotProblem(Project $project, string $date, string $time, ?int $ignore = null): ?string
    {
        $day = Carbon::parse($date, self::TIMEZONE)->startOfDay();

        if ($day->isSunday()) {
            return ucfirst(static::NOUN).'s are held Monday to Saturday.';
        }

        if ($holiday = Holidays::name($day)) {
            return "We're closed on {$holiday}. Please pick another day.";
        }

        if ($day->lt($this->earliestDate($project))) {
            return $this->tooEarlyMessage($project);
        }

        if ($day->gt($this->latestDate($project))) {
            return $this->tooLateMessage($project);
        }

        if (! in_array($time, $this->slotTimes(), true)) {
            return 'Please pick one of the time slots shown.';
        }

        [$start, $end] = $this->slotBounds($date, $time);

        if ($this->overlapping($project, $start, $end, $ignore)) {
            return 'This time slot was just taken. Please pick another one.';
        }

        return null;
    }

    /**
     * Open start times per day, from the earliest date to the latest:
     * ['2026-11-23' => ['09:00', '11:00', ...], ...]. Days with no open slot are left out.
     *
     * @return array<string, list<string>>
     */
    public function availableSlots(Project $project): array
    {
        $from = $this->earliestDate($project);
        $to = $this->latestDate($project);

        if ($from->gt($to)) {
            return [];
        }

        $busy = ProjectSchedule::query()
            ->tap(fn (Builder $q) => $this->scopeBusy($q, $project))
            ->where('schedule_type', static::TYPE)
            ->whereIn('schedule_status', ProjectSchedule::ACTIVE_STATUSES)
            ->where('start_datetime', '<', $to->copy()->addDay()->toDateString())
            ->where('end_datetime', '>', $from->toDateString())
            ->get(['start_datetime', 'end_datetime']);

        $slots = [];

        for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
            if ($day->isSunday() || Holidays::isHoliday($day)) {
                continue;
            }

            $date = $day->toDateString();
            $open = array_values(array_filter($this->slotTimes(), function (string $time) use ($date, $busy) {
                [$start, $end] = $this->slotBounds($date, $time);

                [$from, $until] = $this->withTravel($start, $end);

                return $busy->doesntContain(fn (ProjectSchedule $s) => $s->start_datetime->lt($until) && $s->end_datetime->gt($from));
            }));

            if ($open !== []) {
                $slots[$date] = $open;
            }
        }

        return $slots;
    }

    /** @return array{0: Carbon, 1: Carbon} the slot's start and end (wall-clock time, as stored) */
    public function slotBounds(string $date, string $time): array
    {
        $start = Carbon::parse("{$date} {$time}");

        return [$start, $start->copy()->addMinutes(static::SLOT_MINUTES)];
    }

    /** The rules the booking form shows. @return array<string, mixed> */
    public function rules(Project $project): array
    {
        return [
            'earliestDate' => $this->earliestDate($project)->toDateString(),
            'latestDate' => $this->latestDate($project)->toDateString(),
            // The last day to book, when the appointment has its own booking week (ConsultationScheduler).
            'bookBy' => null,
            // How the booking window reads after "Book by …", e.g. "within a week of approval".
            'bookByText' => null,
            'leadDays' => static::LEAD_DAYS,
            'changeCutoffDays' => self::CHANGE_CUTOFF_DAYS,
            'slotTimes' => $this->slotTimes(),
            'slotMinutes' => static::SLOT_MINUTES,
            // Closed days in the window, shown with their name: ['2026-12-25' => 'Christmas Day']
            'holidays' => (object) Holidays::between($this->earliestDate($project), $this->latestDate($project)),
        ];
    }

    /** The slot widened by the travel time on both sides. @return array{0: CarbonInterface, 1: CarbonInterface} */
    private function withTravel(CarbonInterface $start, CarbonInterface $end): array
    {
        return [$start->copy()->subMinutes(static::TRAVEL_MINUTES), $end->copy()->addMinutes(static::TRAVEL_MINUTES)];
    }

    private function overlapping(Project $project, CarbonInterface $start, CarbonInterface $end, ?int $ignore): bool
    {
        [$start, $end] = $this->withTravel($start, $end);

        return ProjectSchedule::query()
            ->tap(fn (Builder $q) => $this->scopeBusy($q, $project))
            ->where('schedule_type', static::TYPE)
            ->whereIn('schedule_status', ProjectSchedule::ACTIVE_STATUSES)
            ->when($ignore !== null, fn ($q) => $q->where('schedule_id', '!=', $ignore))
            ->where('start_datetime', '<', $end->toDateTimeString())
            ->where('end_datetime', '>', $start->toDateTimeString())
            ->exists();
    }
}

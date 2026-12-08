<?php

namespace App\Services;

use App\Http\Requests\Customer\ServiceRequestRequest;
use App\Models\ServiceRequest;
use Illuminate\Support\Carbon;

/**
 * Which days a customer can pick on the request form, in Manila time. The calendar and
 * the server check read the same rules:
 *
 *  - earliest: 2 weeks from today for a standard event; 1 month for a custom project
 *    (the same day of the next month, or its last day when that month is shorter);
 *  - latest: 1 year from today (config scheduling.max_years_ahead), for the event date or
 *    a custom project's first day;
 *  - regular holidays (Holidays) can't be the event date or a custom project's first day;
 *    a multi-day custom run may go through one;
 *  - fully booked days: a day with config('scheduling.events_per_day') approved events
 *    (EventDates::eventsPerDay). Every day of a custom run must have room.
 */
class RequestDates
{
    public static function today(): Carbon
    {
        return Carbon::now(ConsultationScheduler::TIMEZONE)->startOfDay();
    }

    public static function earliest(string $type): Carbon
    {
        return $type === ServiceRequest::TYPE_CUSTOM
            ? self::today()->addMonthsNoOverflow(ServiceRequestRequest::MIN_CUSTOM_LEAD_MONTHS)
            : self::today()->addDays(ServiceRequestRequest::MIN_LEAD_DAYS);
    }

    public static function latest(): Carbon
    {
        return self::today()->addYearsNoOverflow(max(1, (int) config('scheduling.max_years_ahead', 1)));
    }

    /**
     * For the request form's calendars: the first and last day each type can pick, the
     * holidays and the fully booked days in between (a custom run may end up to its longest
     * length after the latest first day).
     *
     * @return array<string, mixed>
     */
    public static function calendar(): array
    {
        $from = self::earliest(ServiceRequest::TYPE_STANDARD);
        $to = self::latest()->addDays(ServiceRequestRequest::MAX_PROJECT_DAYS);

        return [
            'standard' => ['earliest' => $from->toDateString(), 'latest' => self::latest()->toDateString()],
            'custom' => ['earliest' => self::earliest(ServiceRequest::TYPE_CUSTOM)->toDateString(), 'latest' => self::latest()->toDateString()],
            'perDay' => EventDates::perDay(),
            'holidays' => (object) Holidays::between($from, $to),
            'fullDays' => EventDates::fullDays($from, $to),
        ];
    }

    /** Why an event date (or a custom project's first day) can't be picked, or null. */
    public static function dayProblem(string $date): ?string
    {
        if ($holiday = Holidays::name($date)) {
            return Carbon::parse($date)->format('M j, Y')." is a holiday ({$holiday}). Pick another date.";
        }

        return self::fullDayIn($date, $date);
    }

    /** The first fully booked day from one date to another, as a message, or null when every day has room. */
    public static function fullDayIn(string $start, string $end): ?string
    {
        $full = EventDates::fullDays(Carbon::parse($start), Carbon::parse($end));

        return $full === [] ? null : Carbon::parse($full[0])->format('M j, Y').' is fully booked. Pick another date.';
    }
}

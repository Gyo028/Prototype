<?php

namespace App\Services;

use App\Http\Requests\Customer\ServiceRequestRequest;
use App\Models\ServiceRequest;
use Illuminate\Support\Carbon;

/**
 * Which days a customer can pick on the request form, in Manila time. The calendar and
 * the server check read the same rules:
 *
 *  - earliest: 1 month from today for a standard event (the same day of the next month,
 *    or its last day when that month is shorter); 2 weeks for a custom project;
 *  - latest: 1 year from today (config scheduling.max_years_ahead), for the event date or
 *    a custom project's first day;
 *  - a standard event date can't be a regular holiday (Holidays) or a fully booked day: a
 *    day with config('scheduling.events_per_day') approved standard events
 *    (EventDates::eventsPerDay);
 *  - a custom project's dates are only a target: no day is closed to it and the customer
 *    sees no other project's dates. The Project Manager decides on review.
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
            ? self::today()->addDays(ServiceRequestRequest::MIN_CUSTOM_LEAD_DAYS)
            : self::today()->addMonthsNoOverflow(ServiceRequestRequest::MIN_STANDARD_LEAD_MONTHS);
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

    /** Why a standard event date can't be picked, or null. */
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

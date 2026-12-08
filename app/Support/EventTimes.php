<?php

namespace App\Support;

use App\Http\Requests\Customer\ServiceRequestRequest;
use Closure;
use Illuminate\Support\Carbon;

/**
 * The start and end time of a standard event (HH:MM).
 *
 * An event may run past midnight: an end time at or before the start time is on the next
 * day (6:00 PM – 2:00 AM), and ends by 2:00 AM at the latest. The event keeps one event
 * date, the day it starts; only its calendar entry ends on the next day. Either way it
 * runs at least ServiceRequestRequest::MIN_EVENT_HOURS.
 */
final class EventTimes
{
    /** The latest an event that runs past midnight can end, on the next day. */
    public const LATEST_END = '02:00';

    public static function minutes(string $time): int
    {
        return (int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2);
    }

    /** True when the end time is on the next day. */
    public static function pastMidnight(string $start, string $end): bool
    {
        return self::minutes($end) <= self::minutes($start);
    }

    /** How long the event runs, in minutes. */
    public static function length(string $start, string $end): int
    {
        $minutes = self::minutes($end) - self::minutes($start);

        return $minutes <= 0 ? $minutes + 24 * 60 : $minutes;
    }

    /** The date the event ends on: the event date, or the next day when it runs past midnight. */
    public static function endDate(string $eventDate, string $start, string $end): string
    {
        return self::pastMidnight($start, $end) ? Carbon::parse($eventDate)->addDay()->toDateString() : $eventDate;
    }

    /** Why the times don't work, or null when they do. */
    public static function problem(string $start, string $end): ?string
    {
        if (self::pastMidnight($start, $end) && self::minutes($end) > self::minutes(self::LATEST_END)) {
            return 'An event that runs past midnight must end by 2:00 AM.';
        }

        if (self::length($start, $end) < ServiceRequestRequest::MIN_EVENT_HOURS * 60) {
            return 'The event must run at least '.ServiceRequestRequest::MIN_EVENT_HOURS.' hours.';
        }

        return null;
    }

    /**
     * A validation rule for the end time, reading the start time from $start (the request's
     * input). A missing or badly formatted start time is reported on its own field.
     */
    public static function rule(Closure $start): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($start) {
            $from = $start();

            if (! is_string($from) || ! preg_match('/^\d{2}:\d{2}/', $from) || ! is_string($value) || ! preg_match('/^\d{2}:\d{2}/', $value)) {
                return;
            }

            if ($problem = self::problem(substr($from, 0, 5), substr($value, 0, 5))) {
                $fail($problem);
            }
        };
    }
}

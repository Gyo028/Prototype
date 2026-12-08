<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * The Philippine regular holidays that every calendar in the system closes on: the
 * consultation and ocular visit booking calendars and the design proposal deadline.
 *
 * Only the general holidays whose dates follow a fixed rule are listed, so the list
 * keeps itself up to date every year:
 *  - fixed dates: New Year's Day, Araw ng Kagitingan, Labor Day, Independence Day,
 *    Bonifacio Day, Christmas Day and Rizal Day;
 *  - National Heroes Day, the last Monday of August;
 *  - Maundy Thursday and Good Friday, counted back from Easter Sunday.
 * Eid'l Fitr and Eid'l Adha are proclaimed each year, so their dates are listed in
 * config/scheduling.php (proclaimed_holidays) and added here.
 */
class Holidays
{
    private const FIXED = [
        '01-01' => "New Year's Day",
        '04-09' => 'Araw ng Kagitingan',
        '05-01' => 'Labor Day',
        '06-12' => 'Independence Day',
        '11-30' => 'Bonifacio Day',
        '12-25' => 'Christmas Day',
        '12-30' => 'Rizal Day',
    ];

    /** @var array<int, array<string, string>> */
    private static array $years = [];

    /**
     * The holidays of one year, by date: ['2026-04-02' => 'Maundy Thursday', ...].
     *
     * @return array<string, string>
     */
    public static function forYear(int $year): array
    {
        if (isset(self::$years[$year])) {
            return self::$years[$year];
        }

        $days = [];
        foreach (self::FIXED as $monthDay => $name) {
            $days["{$year}-{$monthDay}"] = $name;
        }

        $easter = self::easter($year);
        $days[$easter->copy()->subDays(3)->toDateString()] = 'Maundy Thursday';
        $days[$easter->copy()->subDays(2)->toDateString()] = 'Good Friday';

        $heroes = Carbon::create($year, 8, 31);
        while (! $heroes->isMonday()) {
            $heroes->subDay();
        }
        $days[$heroes->toDateString()] = 'National Heroes Day';

        foreach ((array) config('scheduling.proclaimed_holidays', []) as $date => $name) {
            if (str_starts_with((string) $date, $year.'-')) {
                $days[(string) $date] = (string) $name;
            }
        }

        ksort($days);

        return self::$years[$year] = $days;
    }

    /** The holiday's name, or null when the day is not a holiday. */
    public static function name(CarbonInterface|string $day): ?string
    {
        $date = is_string($day) ? substr($day, 0, 10) : $day->toDateString();

        return self::forYear((int) substr($date, 0, 4))[$date] ?? null;
    }

    public static function isHoliday(CarbonInterface|string $day): bool
    {
        return self::name($day) !== null;
    }

    /**
     * The holidays from one date to another, both included.
     *
     * @return array<string, string>
     */
    public static function between(CarbonInterface $from, CarbonInterface $to): array
    {
        $days = [];
        for ($year = $from->year; $year <= $to->year; $year++) {
            $days += self::forYear($year);
        }

        $first = $from->toDateString();
        $last = $to->toDateString();

        return array_filter($days, fn (string $date) => $date >= $first && $date <= $last, ARRAY_FILTER_USE_KEY);
    }

    /** Easter Sunday (Gregorian calendar, the anonymous algorithm). */
    private static function easter(int $year): Carbon
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return Carbon::create($year, $month, $day)->startOfDay();
    }
}

<?php

namespace App\Services;

/**
 * The short statements under the Owner dashboard's charts.
 *
 * Each statement is written from the same figures its chart draws, with a fixed wording
 * for each case (up, down, unchanged, nothing to compare with, no records). They report
 * what the records show and never predict or recommend. No database access here: the
 * figures come in as plain arrays, so every case can be tested directly.
 */
class OwnerDashboardStatements
{
    /** "₱412,500", or "₱412,500.50" when there are centavos (as on screen). */
    public static function peso(float $amount): string
    {
        $abs = round(abs($amount), 2);
        $decimals = floor($abs) == $abs ? 0 : 2;

        return ($amount < 0 ? '-' : '').'₱'.number_format($abs, $decimals);
    }

    /** Whole-number change from the previous period, or null when there is nothing to compare with. */
    public static function change(float $current, float $previous): ?int
    {
        if ($previous <= 0) {
            return null;
        }

        return (int) round(($current - $previous) / $previous * 100);
    }

    /**
     * Cash flow for the period, compared with the previous one, plus the trend behind the chart.
     *
     * @param  array{cashIn: float, cashOut: float, net: float, previousCashIn: float, previousCashOut: float}  $f
     * @param  list<array{cashIn: float, cashOut: float}>  $trend  the chart's months, oldest first
     */
    public function cashFlow(array $f, string $label, string $previousLabel, array $trend, string $trendLabel, bool $periodIsLastTrendMonth): string
    {
        if ($f['cashIn'] == 0.0 && $f['cashOut'] == 0.0) {
            return "No payments or expenses were recorded for {$label}.";
        }

        $sentences = [];

        $sentences[] = $f['cashIn'] > 0
            ? 'Cash in for '.$label.' is '.self::peso($f['cashIn']).$this->compared($f['cashIn'], $f['previousCashIn'], $previousLabel).'.'
            : "No payments were recorded for {$label}.";

        $net = $f['net'];
        $outPart = $f['cashOut'] > 0
            ? 'Expenses came to '.self::peso($f['cashOut']).$this->comparedInBrackets($f['cashOut'], $f['previousCashOut'], $previousLabel)
            : 'No expenses were recorded';

        if ($net > 0) {
            $netPart = ', leaving a net cash flow of '.self::peso($net);
            if ($periodIsLastTrendMonth && $this->isHighest($trend)) {
                $netPart .= ', the highest in '.$trendLabel;
            }
        } elseif ($net < 0 && $f['cashIn'] == 0.0) {
            $netPart = ', for a net cash flow of '.self::peso($net);
        } elseif ($net < 0) {
            $netPart = ', more than the cash in, for a net cash flow of '.self::peso($net);
        } else {
            $netPart = ', the same as the cash in, for a net cash flow of '.self::peso(0);
        }
        $sentences[] = $outPart.$netPart.'.';

        $active = array_values(array_filter($trend, fn ($m) => $m['cashIn'] > 0 || $m['cashOut'] > 0));
        if (count($active) >= 2) {
            $ahead = count(array_filter($trend, fn ($m) => $m['cashIn'] > $m['cashOut']));
            $months = count($trend);
            // Named once in the sentence before when it already mentions the months ("the highest in ...").
            $span = str_contains(end($sentences), $trendLabel) ? "these {$months} months" : $trendLabel;
            $sentences[] = match (true) {
                $ahead === $months => "Cash in was higher than cash out in every one of {$span}.",
                $ahead === 0 => "Cash out was equal to or higher than cash in in every one of {$span}.",
                default => "Cash in was higher than cash out in {$ahead} of {$span}.",
            };
        }

        return implode(' ', $sentences);
    }

    /**
     * Costs by category, and the project that cost the most.
     *
     * @param  list<array{label: string, amount: float, share: float}>  $categories  largest first
     * @param  list<array{code: string, title: string, total: float}>  $projects  highest cost first
     */
    public function costs(float $total, array $categories, array $projects, string $label): string
    {
        if ($total <= 0) {
            return "No expenses were recorded for {$label}.";
        }

        $used = array_values(array_filter($categories, fn ($c) => $c['amount'] > 0));
        $top = $used[0];

        if (count($used) === 1) {
            $sentence = 'All costs for '.$label.' were '.strtolower($top['label']).', at '.self::peso($top['amount']).'.';
        } else {
            $sentence = $top['label'].' took the largest share of costs at '.$this->percent($top['amount'], $total).' ('.self::peso($top['amount']).'), followed by '
                .strtolower($used[1]['label']).' at '.$this->percent($used[1]['amount'], $total).'.';
        }

        $sentences = [$sentence];

        if (count($projects) === 1) {
            $sentences[] = "All of it was spent on {$projects[0]['title']} ({$projects[0]['code']}).";
        } elseif (count($projects) > 1) {
            $sentences[] = "{$projects[0]['title']} ({$projects[0]['code']}) had the highest costs, at ".self::peso($projects[0]['total']).'.';
        }

        return implode(' ', $sentences);
    }

    /**
     * Where the cash in came from, by bill type.
     *
     * @param  list<array{label: string, amount: float}>  $byBill  labels in the plural, e.g. "Final bills"
     */
    public function cashIn(array $byBill, string $label): string
    {
        $total = array_sum(array_column($byBill, 'amount'));

        if ($total <= 0) {
            return "No payments were recorded for {$label}.";
        }

        $used = array_values(array_filter($byBill, fn ($b) => $b['amount'] > 0));
        usort($used, fn ($a, $b) => $b['amount'] <=> $a['amount']);
        $top = array_shift($used);

        if ($used === []) {
            return 'All of the cash in for '.$label.' ('.self::peso($total).') came from '.strtolower($top['label']).'.';
        }

        $sentences = [$top['label'].' brought in '.$this->percent($top['amount'], $total).' of the cash in for '.$label.' ('.self::peso($top['amount']).').'];

        $rest = array_map(fn ($b) => strtolower($b['label']).' '.$this->percent($b['amount'], $total), $used);
        $sentences[] = count($rest) === 1
            ? ucfirst($this->firstMadeUp($rest[0])).'.'
            : ucfirst($this->firstMadeUp($rest[0])).', and '.$rest[1].'.';

        return implode(' ', $sentences);
    }

    /**
     * How much of what was billed in the period has been paid.
     *
     * @param  array{billed: float, collected: float, unpaid: float, unpaidCount: int, overdueCount: int}  $c
     */
    public function collection(array $c, string $label): string
    {
        if ($c['billed'] <= 0) {
            return "No bills were issued in {$label}.";
        }

        $first = $this->collectedPercent($c['collected'], $c['billed']).' of the '.self::peso($c['billed']).' billed in '.$label.' has been collected.';

        if ($c['unpaidCount'] === 0) {
            return $first.' Every bill issued in this period is paid.';
        }

        $second = self::peso($c['unpaid']).' is still unpaid across '.$this->count($c['unpaidCount'], 'bill');
        $second .= match (true) {
            $c['overdueCount'] === 0 => '.',
            $c['overdueCount'] === $c['unpaidCount'] && $c['unpaidCount'] === 1 => ', which is overdue.',
            $c['overdueCount'] === $c['unpaidCount'] => ', all of them overdue.',
            default => ', '.$c['overdueCount'].' of which '.($c['overdueCount'] === 1 ? 'is' : 'are').' overdue.',
        };

        return $first.' '.$second;
    }

    /**
     * Where the projects stand today.
     *
     * @param  list<array{label: string, count: int, phase: string}>  $stages  phase: planning | execution | closed
     */
    public function projects(array $stages): string
    {
        $total = array_sum(array_column($stages, 'count'));

        if ($total === 0) {
            return 'No project records available.';
        }

        $sum = fn (string $phase) => array_sum(array_column(array_filter($stages, fn ($s) => $s['phase'] === $phase), 'count'));
        $planning = $sum('planning');
        $execution = $sum('execution');
        $ongoing = $planning + $execution;
        $closed = array_column(array_filter($stages, fn ($s) => $s['phase'] === 'closed'), 'count', 'label');
        $completed = $closed['Completed'] ?? 0;
        $cancelled = $closed['Cancelled'] ?? 0;

        $sentences = [];

        if ($ongoing === 0) {
            $sentences[] = 'No projects are ongoing right now.';
        } else {
            $sentences[] = $this->count($ongoing, 'project').' '.($ongoing === 1 ? 'is' : 'are').' ongoing: '
                .$planning.' in planning and '.$execution.' in fabrication or installation.';

            if ($ongoing > 1) {
                $open = array_filter($stages, fn ($s) => $s['phase'] !== 'closed');
                $most = max(array_column($open, 'count'));
                $busiest = array_values(array_column(array_filter($open, fn ($s) => $s['count'] === $most), 'label'));
                $sentences[] = count($busiest) === 1
                    ? "{$busiest[0]} has the most projects, at {$most}."
                    : $this->joinNames($busiest).' have the most projects, at '.$most.' each.';
            }
        }

        $sentences[] = match (true) {
            $completed > 0 && $cancelled > 0 => $this->count($completed, 'project').' '.($completed === 1 ? 'has' : 'have').' been completed and '.$cancelled.' cancelled.',
            $completed > 0 => $this->count($completed, 'project').' '.($completed === 1 ? 'has' : 'have').' been completed.',
            $cancelled > 0 => 'No projects have been completed yet, and '.$cancelled.' '.($cancelled === 1 ? 'was' : 'were').' cancelled.',
            default => 'No projects have been completed yet.',
        };

        return implode(' ', $sentences);
    }

    /**
     * Customer reviews so far: how many, the average and how many gave 5 stars.
     *
     * @param  list<array{stars: int, count: int}>  $breakdown
     */
    public function feedback(int $count, ?float $average, array $breakdown): string
    {
        if ($count === 0 || $average === null) {
            return 'No customer reviews yet.';
        }

        $five = array_column($breakdown, 'count', 'stars')[5] ?? 0;
        $first = $count === 1
            ? '1 customer has left a review, rating us '.$this->stars($average).' out of 5.'
            : $count.' customers have left a review, with an average rating of '.$this->stars($average).' out of 5.';

        if ($count === 1) {
            return $first;
        }

        $second = match (true) {
            $five === $count => 'All of them gave 5 stars.',
            $five === 0 => 'None of them gave 5 stars yet.',
            default => $five.' of them gave 5 stars.',
        };

        return $first.' '.$second;
    }

    /* ---------------- wording helpers ---------------- */

    /** ", up 16% from November 2026", or nothing when there is nothing to compare with. */
    private function compared(float $current, float $previous, string $previousLabel): string
    {
        $change = self::change($current, $previous);

        return match (true) {
            $change === null => '',
            $change > 0 => ", up {$change}% from {$previousLabel}",
            $change < 0 => ', down '.abs($change)."% from {$previousLabel}",
            $current == $previous => ", the same as {$previousLabel}",
            default => ", about the same as {$previousLabel}",
        };
    }

    /** " (up 10% from November 2026)", or nothing. */
    private function comparedInBrackets(float $current, float $previous, string $previousLabel): string
    {
        $text = $this->compared($current, $previous, $previousLabel);

        return $text === '' ? '' : ' ('.substr($text, 2).')';
    }

    /** @param  list<array{cashIn: float, cashOut: float}>  $trend */
    private function isHighest(array $trend): bool
    {
        $nets = array_map(fn ($m) => $m['cashIn'] - $m['cashOut'], $trend);
        $last = array_pop($nets);
        $earlierActive = array_filter($trend, fn ($m) => $m['cashIn'] > 0 || $m['cashOut'] > 0);

        return $nets !== [] && count($earlierActive) >= 2 && $last > max($nets);
    }

    private function percent(float $part, float $total): string
    {
        $p = round($part / $total * 100);

        return ($p < 1 ? 'less than 1' : (int) $p).'%';
    }

    /** Rounded down, so an unfinished collection never reads as 100%. */
    private function collectedPercent(float $collected, float $billed): string
    {
        if ($collected <= 0) {
            return '0%';
        }

        $p = (int) floor($collected / $billed * 100);

        return ($p < 1 ? 'Less than 1' : $p).'%';
    }

    /** "reservation fees 23%" → "reservation fees made up 23%" */
    private function firstMadeUp(string $item): string
    {
        $pos = strrpos($item, ' ');

        return substr($item, 0, $pos).' made up'.substr($item, $pos);
    }

    /** "4.6", or "5" for a whole number. */
    private function stars(float $average): string
    {
        return rtrim(rtrim(number_format($average, 1), '0'), '.');
    }

    private function count(int $n, string $noun): string
    {
        return $n.' '.$noun.($n === 1 ? '' : 's');
    }

    /** @param  list<string>  $names */
    private function joinNames(array $names): string
    {
        $last = array_pop($names);

        return implode(', ', $names).' and '.$last;
    }
}

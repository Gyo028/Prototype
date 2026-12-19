<?php

namespace App\Services;

use App\Http\Controllers\ProjectManager\ProjectController as PmProjectController;
use App\Models\Billing;
use App\Models\Project;
use App\Models\ProjectStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The Owner's dashboard: the business's cash flow, costs, collections and projects for a
 * month, a quarter or a year, each with a short statement of what it shows.
 *
 * Cash in and cash out come from the same queries as the Bookkeeper's financial reports
 * (FinancialReports), so the dashboard and the exported reports always agree. Projects by
 * stage is where the projects stand today, whatever period is picked.
 */
class OwnerDashboard
{
    /** Months in the cash flow chart for a month or a quarter; a year shows its 12 months. */
    public const TREND_MONTHS = 6;

    /** The stages shown, in workflow order, with the phase each belongs to. */
    public const STAGES = [
        'Consultation' => 'planning',
        'Ocular Visit' => 'planning',
        'Proposal' => 'planning',
        'Contract' => 'planning',
        'Fabrication' => 'execution',
        'Installation' => 'execution',
        'Completed' => 'closed',
        'Cancelled' => 'closed',
    ];

    public function __construct(
        private readonly FinancialReports $reports,
        private readonly Billings $billings,
        private readonly OwnerDashboardStatements $statements,
        private readonly ProjectReviews $reviews,
    ) {}

    /**
     * The period asked for, or the current month when none (or an invalid one) is given.
     *
     * @return array{type: string, value: string}
     */
    public function period(?string $type, ?string $value): array
    {
        $patterns = ['month' => '/^\d{4}-(0[1-9]|1[0-2])$/', 'quarter' => '/^\d{4}-Q[1-4]$/', 'year' => '/^\d{4}$/'];

        if ($type !== null && isset($patterns[$type]) && $value !== null && preg_match($patterns[$type], $value)) {
            return ['type' => $type, 'value' => $value];
        }

        return ['type' => 'month', 'value' => now()->format('Y-m')];
    }

    /**
     * The periods that can be picked: every period with payments or expenses, plus the
     * current month, quarter and year, newest first.
     *
     * @return array{month: list<array{value: string, label: string}>, quarter: list<array{value: string, label: string}>, year: list<array{value: string, label: string}>}
     */
    public function periods(): array
    {
        $periods = $this->reports->periods();
        $today = now();

        $current = [
            'month' => $today->format('Y-m'),
            'quarter' => $today->year.'-Q'.$today->quarter,
            'year' => (string) $today->year,
        ];

        foreach ($current as $type => $value) {
            if (! in_array($value, array_column($periods[$type], 'value'), true)) {
                $periods[$type][] = ['value' => $value, 'label' => $this->reports->range($type, $value)['label']];
            }

            usort($periods[$type], fn ($a, $b) => strcmp($b['value'], $a['value']));
        }

        return $periods;
    }

    /** "December 2026", "Q4 2026" or "2026". */
    public function label(string $type, string $value): string
    {
        return match ($type) {
            'year' => $value,
            'quarter' => str_replace('-', ' ', substr($value, 5)).' '.substr($value, 0, 4),
            default => Carbon::createFromFormat('Y-m-d', "{$value}-01")->format('F Y'),
        };
    }

    /**
     * Cash flow, costs, cash in by bill type and collections for the period, with their statements.
     *
     * @param  array{type: string, value: string}  $period
     * @return array<string, mixed>
     */
    public function finances(array $period): array
    {
        $range = $this->reports->range($period['type'], $period['value']);
        $label = $this->label($period['type'], $period['value']);
        $previous = $this->previous($period);
        $previousRange = $this->reports->range($previous['type'], $previous['value']);
        $previousLabel = $this->label($previous['type'], $previous['value']);

        $cashIn = $this->cashIn($range['start'], $range['end']);
        $cashOut = $this->cashOut($range['start'], $range['end']);
        $previousCashIn = $this->cashIn($previousRange['start'], $previousRange['end']);
        $previousCashOut = $this->cashOut($previousRange['start'], $previousRange['end']);

        $figures = [
            'cashIn' => $cashIn,
            'cashOut' => $cashOut,
            'net' => round($cashIn - $cashOut, 2),
            'previousCashIn' => $previousCashIn,
            'previousCashOut' => $previousCashOut,
        ];

        [$trend, $trendLabel] = $this->trend($period, $range['end']);

        $costs = $this->reports->costSummary($range['start'], $range['end'], null);
        $categories = collect($costs['categories'])->map(fn ($c) => [
            'label' => $c['label'],
            'amount' => (float) $c['amount'],
            'share' => (float) $c['share'],
        ])->values()->all();
        $topProjects = collect($costs['projects'])->take(3)->map(fn ($p) => [
            'code' => $p['code'],
            'title' => $p['title'],
            'total' => (float) $p['total'],
        ])->values()->all();

        $byBill = $this->cashInByBill($range['start'], $range['end']);
        $collection = $this->collection($range['start'], $range['end']);

        return [
            'label' => $label,
            'previousLabel' => $previousLabel,
            'summary' => [
                ...$figures,
                'cashInChange' => OwnerDashboardStatements::change($cashIn, $previousCashIn),
                'cashOutChange' => OwnerDashboardStatements::change($cashOut, $previousCashOut),
            ],
            'trend' => ['label' => $trendLabel, 'months' => $trend],
            'costs' => ['total' => (float) $costs['total'], 'categories' => $categories, 'topProjects' => $topProjects],
            'cashInByBill' => $byBill,
            'collection' => $collection,
            'statements' => [
                'cashFlow' => $this->statements->cashFlow($figures, $label, $previousLabel, $trend, $trendLabel, $period['type'] === 'month'),
                'costs' => $this->statements->costs((float) $costs['total'], $categories, $topProjects, $label),
                'cashIn' => $this->statements->cashIn($byBill, $label),
                'collection' => $this->statements->collection($collection, $label),
            ],
        ];
    }

    /**
     * Where the projects stand today: how many are at each stage, with the statement.
     *
     * @return array{stages: list<array{label: string, count: int, phase: string}>, ongoing: int, completed: int, statement: string}
     */
    public function projects(): array
    {
        $counts = Project::query()
            ->join('project_statuses', 'project_statuses.status_id', '=', 'projects.current_status_id')
            ->selectRaw('project_statuses.status_name as status_name, count(*) as total')
            ->groupBy('project_statuses.status_name')
            ->pluck('total', 'status_name');

        $byStage = array_fill_keys(array_keys(self::STAGES), 0);
        foreach ($counts as $statusName => $total) {
            $stage = PmProjectController::STATUS_NAMES[$statusName] ?? null;
            if ($stage !== null && isset($byStage[$stage])) {
                $byStage[$stage] += (int) $total;
            }
        }

        $stages = collect($byStage)->map(fn (int $count, string $stage) => [
            'label' => $stage,
            'count' => $count,
            'phase' => self::STAGES[$stage],
        ])->values()->all();

        $ongoing = collect($stages)->where('phase', '!==', 'closed')->sum('count');

        return [
            'stages' => $stages,
            'ongoing' => (int) $ongoing,
            'completed' => $byStage['Completed'],
            'statement' => $this->statements->projects($stages),
        ];
    }

    /**
     * Customer feedback for the panel: all reviews so far, not the picked period (one month
     * often has only one or two reviews).
     *
     * @return array<string, mixed>
     */
    public function feedback(): array
    {
        $summary = $this->reviews->summary();

        return [
            ...$summary,
            'statement' => $this->statements->feedback($summary['count'], $summary['average'], $summary['breakdown']),
        ];
    }

    /* ---------------- figures ---------------- */

    private function cashIn(Carbon $start, Carbon $end): float
    {
        return round((float) $this->reports->verifiedPayments($start, $end)->sum('amount_paid'), 2);
    }

    private function cashOut(Carbon $start, Carbon $end): float
    {
        return round((float) $this->reports->activeExpenses($start, $end)->sum('amount'), 2);
    }

    /** @return list<array{label: string, amount: float}> labels in the plural, e.g. "Final bills" */
    private function cashInByBill(Carbon $start, Carbon $end): array
    {
        $payments = $this->reports->verifiedPayments($start, $end)
            ->select(['payment_id', 'billing_id', 'amount_paid'])
            ->with('billing:billing_id,billing_type')
            ->get();

        return collect(FinancialReports::BILL_TYPES)->map(fn (string $label, string $type) => [
            'label' => $label.'s',
            'amount' => round((float) $payments->filter(fn ($p) => $p->billing?->billing_type === $type)->sum('amount_paid'), 2),
        ])->values()->all();
    }

    /**
     * Bills issued in the period and how much of them is paid. Unpaid bills of cancelled
     * projects are left out: they will not be collected.
     *
     * @return array{billed: float, collected: float, unpaid: float, unpaidCount: int, overdueCount: int, rate: int}
     */
    private function collection(Carbon $start, Carbon $end): array
    {
        $cancelledId = ProjectStatus::idFor(ProjectStatus::CANCELLED);
        $today = now()->startOfDay();

        $bills = Billing::query()
            ->select(['billing_id', 'project_id', 'amount', 'billing_type', 'status', 'due_date', 'issued_at'])
            ->where('issued_at', '>=', $start)
            ->where('issued_at', '<', $end->copy()->addDay())
            ->with(['payments', 'project:project_id,current_status_id'])
            ->get()
            ->map(fn (Billing $b) => ['bill' => $b, 'paid' => $this->billings->isPaid($b)])
            ->reject(fn ($row) => ! $row['paid'] && (int) $row['bill']->project?->current_status_id === $cancelledId);

        /** @var Collection<int, array{bill: Billing, paid: bool}> $unpaid */
        $unpaid = $bills->reject(fn ($row) => $row['paid']);

        $billed = round((float) $bills->sum(fn ($row) => (float) $row['bill']->amount), 2);
        $collected = round((float) $bills->where('paid', true)->sum(fn ($row) => (float) $row['bill']->amount), 2);

        return [
            'billed' => $billed,
            'collected' => $collected,
            'unpaid' => round($billed - $collected, 2),
            'unpaidCount' => $unpaid->count(),
            'overdueCount' => $unpaid->filter(fn ($row) => $row['bill']->status === Billing::STATUS_OVERDUE
                || ($row['bill']->due_date !== null && $row['bill']->due_date->lt($today)))->count(),
            'rate' => $billed > 0 ? (int) floor($collected / $billed * 100) : 0,
        ];
    }

    /**
     * Cash in and cash out per month for the chart: the 6 months up to the end of a month or
     * quarter, or the 12 months of a year.
     *
     * @param  array{type: string, value: string}  $period
     * @return array{0: list<array{key: string, label: string, fullLabel: string, cashIn: float, cashOut: float}>, 1: string}
     */
    private function trend(array $period, Carbon $periodEnd): array
    {
        $months = $period['type'] === 'year' ? 12 : self::TREND_MONTHS;
        $last = $periodEnd->copy()->startOfMonth();
        $first = $last->copy()->subMonthsNoOverflow($months - 1);
        $end = $last->copy()->endOfMonth()->startOfDay();

        $payments = $this->reports->verifiedPayments($first, $end)->get(['payment_date', 'amount_paid'])
            ->groupBy(fn ($p) => Carbon::parse($p->payment_date)->format('Y-m'));
        $expenses = $this->reports->activeExpenses($first, $end)->get(['expense_date', 'amount'])
            ->groupBy(fn ($e) => Carbon::parse($e->expense_date)->format('Y-m'));

        $rows = [];
        for ($m = $first->copy(); $m->lte($last); $m->addMonthNoOverflow()) {
            $key = $m->format('Y-m');
            $rows[] = [
                'key' => $key,
                'label' => $m->format('M'),
                'fullLabel' => $m->format('F Y'),
                'cashIn' => round((float) ($payments[$key] ?? collect())->sum('amount_paid'), 2),
                'cashOut' => round((float) ($expenses[$key] ?? collect())->sum('amount'), 2),
            ];
        }

        $label = $period['type'] === 'year'
            ? 'the 12 months of '.$period['value']
            : "the {$months} months to {$last->format('F Y')}";

        return [$rows, $label];
    }

    /**
     * The period just before: the month, quarter or year before.
     *
     * @param  array{type: string, value: string}  $period
     * @return array{type: string, value: string}
     */
    private function previous(array $period): array
    {
        $range = $this->reports->range($period['type'], $period['value']);
        $start = $range['start'];

        return match ($period['type']) {
            'year' => ['type' => 'year', 'value' => (string) ((int) $period['value'] - 1)],
            'quarter' => (function () use ($start) {
                $prev = $start->copy()->subMonthsNoOverflow(3);

                return ['type' => 'quarter', 'value' => $prev->year.'-Q'.$prev->quarter];
            })(),
            default => ['type' => 'month', 'value' => $start->copy()->subMonthNoOverflow()->format('Y-m')],
        };
    }
}

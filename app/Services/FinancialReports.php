<?php

namespace App\Services;

use App\Enums\ExpenseType;
use App\Http\Controllers\Customer\ProjectController as CustomerProjectController;
use App\Http\Controllers\ProjectManager\ProjectController as PmProjectController;
use App\Models\Billing;
use App\Models\Payment;
use App\Models\Project;
use App\Models\ProjectExpense;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The Bookkeeper's financial reports: the cash flow statement and the cost summary,
 * for a month, a quarter or a year, for all projects or one.
 *
 * Cash in counts only verified payments, by the date the customer paid. Cash out and costs
 * count active expenses by their expense date; archived expenses are left out. The same
 * figures feed the on-screen report, the PDF and the Excel file.
 */
class FinancialReports
{
    public const CASH_FLOW = 'cash_flow';

    public const COST_SUMMARY = 'cost_summary';

    public const REPORTS = [self::CASH_FLOW => 'Cash flow statement', self::COST_SUMMARY => 'Cost summary'];

    public const PERIOD_TYPES = ['month', 'quarter', 'year'];

    /** Transactions per page on screen; the exports always have all of them. */
    public const PAGE_SIZE = 8;

    public const BILL_TYPES = [
        Billing::TYPE_RESERVATION_FEE => 'Reservation fee',
        Billing::TYPE_FINAL_BILLING => 'Final bill',
        Billing::TYPE_ADDITIONAL_CHARGE => 'Additional charge',
    ];

    /** "QR Ph", "Cash" or "Cheque" */
    public static function methodLabel(?string $method): string
    {
        return match ($method) {
            Payment::METHOD_CASH => 'Cash',
            Payment::METHOD_CHEQUE => 'Cheque',
            default => 'QR Ph',
        };
    }

    /**
     * The periods that can be picked, newest first: every month, quarter and year from the
     * first recorded payment or expense up to the latest one.
     *
     * @return array{month: list<array{value: string, label: string}>, quarter: list<array{value: string, label: string}>, year: list<array{value: string, label: string}>}
     */
    public function periods(): array
    {
        $dates = collect([
            ProjectExpense::active()->min('expense_date'),
            ProjectExpense::active()->max('expense_date'),
            Payment::query()->where('status', Payment::STATUS_VERIFIED)->min('payment_date'),
            Payment::query()->where('status', Payment::STATUS_VERIFIED)->max('payment_date'),
        ])->filter()->map(fn ($d) => Carbon::parse($d)->startOfMonth());

        $periods = ['month' => [], 'quarter' => [], 'year' => []];

        if ($dates->isEmpty()) {
            return $periods;
        }

        $first = $dates->min();
        for ($month = $dates->max()->copy(); $month->gte($first); $month->subMonthNoOverflow()) {
            $periods['month'][] = ['value' => $month->format('Y-m'), 'label' => $month->format('F Y')];

            $quarter = $month->year.'-Q'.$month->quarter;
            if (! in_array($quarter, array_column($periods['quarter'], 'value'), true)) {
                $periods['quarter'][] = ['value' => $quarter, 'label' => $this->range('quarter', $quarter)['label']];
            }

            $year = (string) $month->year;
            if (! in_array($year, array_column($periods['year'], 'value'), true)) {
                $periods['year'][] = ['value' => $year, 'label' => $year];
            }
        }

        return $periods;
    }

    /**
     * The dates a period covers, with the ways it is written on the report.
     *
     * @return array{start: Carbon, end: Carbon, label: string, heading: string, dates: string, slug: string}
     */
    public function range(string $type, string $value): array
    {
        if ($type === 'year') {
            $start = Carbon::create((int) $value, 1, 1)->startOfDay();
            $end = $start->copy()->endOfYear()->startOfDay();

            return $this->describe($start, $end, $value, "For the year ending {$end->format('F j, Y')}", $value);
        }

        if ($type === 'quarter') {
            [$year, $q] = explode('-Q', $value);
            $start = Carbon::create((int) $year, ((int) $q - 1) * 3 + 1, 1)->startOfDay();
            $end = $start->copy()->endOfQuarter()->startOfDay();
            $label = "Q{$q} {$year}";

            return $this->describe($start, $end, "{$label} ({$start->format('M')}–{$end->format('M')})", "For the quarter ending {$end->format('F j, Y')} ({$label})", "Q{$q}-{$year}");
        }

        $start = Carbon::createFromFormat('Y-m-d', "{$value}-01")->startOfDay();
        $end = $start->copy()->endOfMonth()->startOfDay();

        return $this->describe($start, $end, $start->format('F Y'), "For the month of {$start->format('F Y')}", $start->format('F-Y'));
    }

    /**
     * The cash flow statement.
     *
     * @return array<string, mixed>
     */
    public function cashFlow(Carbon $start, Carbon $end, ?Project $project): array
    {
        $payments = $this->verifiedPayments($start, $end)
            ->select(['payment_id', 'billing_id', 'amount_paid', 'payment_reference', 'payment_date', 'payment_method'])
            ->when($project, fn ($q) => $q->whereHas('billing', fn ($b) => $b->where('project_id', $project->project_id)))
            ->with([
                'billing:billing_id,project_id,billing_type',
                'billing.project:project_id,project_code,service_request_id',
                ...$this->titleRelations('billing.project'),
            ])
            ->orderBy('payment_date')
            ->orderBy('payment_id')
            ->get();

        $expenses = $this->expenses($start, $end, $project)->get();

        $cashIn = $payments->map(fn (Payment $p) => [
            'date' => $p->payment_date->toDateString(),
            'code' => (string) $p->billing->project->project_code,
            'project' => CustomerProjectController::titleOf($p->billing->project->serviceRequest),
            'bill' => self::BILL_TYPES[$p->billing->billing_type] ?? 'Bill',
            'billType' => $p->billing->billing_type,
            'method' => self::methodLabel($p->payment_method),
            'reference' => $p->payment_method === Payment::METHOD_CASH ? null : $p->payment_reference,
            'amount' => (float) $p->amount_paid,
        ])->values();

        $cashOut = $this->expenseRows($expenses);

        $totalIn = round((float) $cashIn->sum('amount'), 2);
        $totalOut = round((float) $cashOut->sum('amount'), 2);

        return [
            'cashIn' => $totalIn,
            'cashOut' => $totalOut,
            'net' => round($totalIn - $totalOut, 2),
            'inCount' => $cashIn->count(),
            'outCount' => $cashOut->count(),
            'inByBill' => collect(self::BILL_TYPES)->map(fn ($label, $type) => [
                'label' => $label.'s',
                'amount' => round((float) $cashIn->where('billType', $type)->sum('amount'), 2),
            ])->values()->all(),
            'outByCategory' => $this->byCategory($cashOut),
            'cashInRows' => $cashIn->all(),
            'cashOutRows' => $cashOut->all(),
        ];
    }

    /**
     * The cash flow's transactions as one dated list for the screen, newest first, one page.
     *
     * @param  array<string, mixed>  $cashFlow
     * @return array{rows: list<array<string, mixed>>, page: int, total: int, pageSize: int}
     */
    public function transactionPage(array $cashFlow, int $page): array
    {
        $rows = collect($cashFlow['cashInRows'])->map(fn ($r) => [
            'date' => $r['date'],
            'description' => "{$r['bill']} · {$r['method']}".($r['method'] === 'Cheque' && $r['reference'] ? " No. {$r['reference']}" : ''),
            'code' => $r['code'],
            'direction' => 'in',
            'amount' => $r['amount'],
        ])->concat(collect($cashFlow['cashOutRows'])->map(fn ($r) => [
            'date' => $r['date'],
            'description' => $r['description'],
            'code' => $r['code'],
            'direction' => 'out',
            'amount' => $r['amount'],
        ]))->sortByDesc('date')->values();

        $last = max(1, (int) ceil($rows->count() / self::PAGE_SIZE));
        $page = min(max(1, $page), $last);

        return [
            'rows' => $rows->forPage($page, self::PAGE_SIZE)->values()->all(),
            'page' => $page,
            'total' => $rows->count(),
            'pageSize' => self::PAGE_SIZE,
        ];
    }

    /**
     * The cost summary: active expenses by category and by project. Costs only.
     *
     * @return array<string, mixed>
     */
    public function costSummary(Carbon $start, Carbon $end, ?Project $project): array
    {
        $rows = $this->expenseRows($this->expenses($start, $end, $project)->get());
        $total = round((float) $rows->sum('amount'), 2);

        $statuses = Project::query()
            ->whereIn('project_id', $rows->pluck('projectId')->unique())
            ->with('status:status_id,status_name')
            ->get(['project_id', 'current_status_id'])
            ->mapWithKeys(fn (Project $p) => [$p->project_id => PmProjectController::STATUS_NAMES[$p->status?->status_name] ?? (string) $p->status?->status_name]);

        $projects = $rows->groupBy('projectId')->map(fn (Collection $items, $id) => [
            'code' => $items->first()['code'],
            'title' => $items->first()['project'],
            'status' => $statuses[$id] ?? '',
            'total' => round((float) $items->sum('amount'), 2),
            'categories' => collect(ExpenseType::cases())->map(fn (ExpenseType $t) => [
                'label' => $t->label(),
                'amount' => round((float) $items->where('category', $t->label())->sum('amount'), 2),
            ])->values()->all(),
            'expenses' => $items->sortBy('date')->values()->all(),
        ])->sortByDesc('total')->values();

        $categories = $this->byCategory($rows);

        return [
            'total' => $total,
            'count' => $rows->count(),
            'projectCount' => $projects->count(),
            'categories' => collect($categories)->map(fn ($c) => [
                ...$c,
                'share' => $total > 0 ? round($c['amount'] / $total * 100, 1) : 0.0,
            ])->sortByDesc('amount')->values()->all(),
            'projects' => $projects->all(),
        ];
    }

    /** "PRJ-S-26-0007 · Andrea's Wedding", or "All projects". */
    public function projectLabel(?Project $project): string
    {
        if (! $project) {
            return 'All projects';
        }

        $project->loadMissing($this->titleRelations(''));

        return "{$project->project_code} · ".CustomerProjectController::titleOf($project->serviceRequest);
    }

    /**
     * Every project, newest first, for the report's project filter.
     *
     * @return list<array{value: int, label: string}>
     */
    public function projectOptions(): array
    {
        return Project::query()
            ->select(['project_id', 'project_code', 'service_request_id', 'created_at'])
            ->with($this->titleRelations(''))
            ->orderByDesc('created_at')
            ->orderByDesc('project_id')
            ->get()
            ->map(fn (Project $p) => ['value' => $p->project_id, 'label' => "{$p->project_code} · ".CustomerProjectController::titleOf($p->serviceRequest)])
            ->all();
    }

    /**
     * The cash flow's cash in: verified payments, by the date the customer paid.
     * Shared with the Owner's dashboard so both count the same money.
     */
    public function verifiedPayments(Carbon $start, Carbon $end): Builder
    {
        return Payment::query()
            ->where('status', Payment::STATUS_VERIFIED)
            ->where('payment_date', '>=', $start)
            ->where('payment_date', '<', $end->copy()->addDay());
    }

    /** The cash flow's cash out: active (not archived) expenses, by their expense date. */
    public function activeExpenses(Carbon $start, Carbon $end): Builder
    {
        return ProjectExpense::active()
            ->whereBetween('expense_date', [$start->toDateString(), $end->toDateString()]);
    }

    /** e.g. "Cash-flow-statement_November-2026_All-projects" */
    public function fileName(string $report, string $periodSlug, ?Project $project): string
    {
        $name = str_replace(' ', '-', ucfirst(self::REPORTS[$report]));

        return "{$name}_{$periodSlug}_".($project?->project_code ?? 'All-projects');
    }

    private function expenses(Carbon $start, Carbon $end, ?Project $project): Builder
    {
        return $this->activeExpenses($start, $end)
            ->select(['expense_id', 'project_id', 'expense_type', 'amount', 'expense_date', 'description', 'receipt_file_path', 'recorded_by'])
            ->when($project, fn ($q) => $q->where('project_id', $project->project_id))
            ->with([
                'recorder:id,name',
                'project:project_id,project_code,service_request_id',
                ...$this->titleRelations('project'),
            ])
            ->orderBy('expense_date')
            ->orderBy('expense_id');
    }

    /** @return Collection<int, array<string, mixed>> */
    private function expenseRows(Collection $expenses): Collection
    {
        return $expenses->map(fn (ProjectExpense $e) => [
            'date' => $e->expense_date->toDateString(),
            'projectId' => $e->project_id,
            'code' => (string) $e->project->project_code,
            'project' => CustomerProjectController::titleOf($e->project->serviceRequest),
            'description' => $e->description,
            'category' => $e->expense_type->label(),
            'receipt' => $e->receipt_file_path !== null,
            'encodedBy' => $e->recorder?->name ?? 'Deleted user',
            'amount' => (float) $e->amount,
        ])->values();
    }

    /** @return list<array{label: string, amount: float}> */
    private function byCategory(Collection $rows): array
    {
        return collect(ExpenseType::cases())->map(fn (ExpenseType $t) => [
            'label' => $t->label(),
            'amount' => round((float) $rows->where('category', $t->label())->sum('amount'), 2),
        ])->values()->all();
    }

    /**
     * The columns a project's title is made from.
     *
     * @return list<string>
     */
    private function titleRelations(string $projectPath): array
    {
        $prefix = $projectPath === '' ? '' : "{$projectPath}.";

        return [
            "{$prefix}serviceRequest:service_request_id,customer_id,event_type_id,request_type,project_title",
            "{$prefix}serviceRequest.customer:customer_id,first_name,last_name",
            "{$prefix}serviceRequest.eventType:event_type_id,event_type_name",
        ];
    }

    /** @return array{start: Carbon, end: Carbon, label: string, heading: string, dates: string, slug: string} */
    private function describe(Carbon $start, Carbon $end, string $label, string $heading, string $slug): array
    {
        $dates = $start->year === $end->year
            ? "{$start->format('M j')} – {$end->format('M j, Y')}"
            : "{$start->format('M j, Y')} – {$end->format('M j, Y')}";

        return ['start' => $start, 'end' => $end, 'label' => $label, 'heading' => $heading, 'dates' => $dates, 'slug' => $slug];
    }
}

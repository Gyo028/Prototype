<?php

namespace App\Services;

use App\Enums\ExpenseType;
use App\Http\Controllers\Customer\ProjectController as CustomerProjectController;
use App\Http\Controllers\ProjectManager\ProjectController as PmProjectController;
use App\Models\Billing;
use App\Models\Payment;
use App\Models\Project;
use App\Models\ProjectExpense;
use App\Models\ProjectStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The Bookkeeper's Projects table and project folder.
 *
 * Every approved project is listed, whatever its step, since expenses can be spent on a
 * project at any time, including one that was later cancelled. The table is paginated in
 * the database and its expense totals are summed there, so a page loads only its own rows.
 */
class BookkeeperProjects
{
    public const PAGE_SIZE = 10;

    public const FILTERS = ['all', 'planning', 'execution', 'completed', 'cancelled'];

    public function __construct(private readonly Billings $billings) {}

    /**
     * One page of the table.
     *
     * @return array{rows: list<array<string, mixed>>, page: int, total: int, pageSize: int}
     */
    public function page(string $search, string $filter, int $page): array
    {
        $query = Project::query()
            ->select(['project_id', 'project_code', 'service_request_id', 'current_status_id', 'created_at'])
            ->with([
                'status:status_id,status_name',
                'serviceRequest:service_request_id,customer_id,event_type_id,request_type,project_title',
                'serviceRequest.customer:customer_id,first_name,middle_name,last_name',
                'serviceRequest.eventType:event_type_id,event_type_name',
            ])
            ->withSum(['expenses as expenses_total' => fn ($q) => $q->whereNull('archived_at')], 'amount')
            ->withCount(['expenses as expenses_count' => fn ($q) => $q->whereNull('archived_at')]);

        $this->applyFilter($query, $filter);
        $this->applySearch($query, $search);

        $paginator = $query->orderByDesc('created_at')->orderByDesc('project_id')->paginate(self::PAGE_SIZE, ['*'], 'page', max(1, $page));

        return [
            'rows' => collect($paginator->items())->map(fn (Project $p) => [
                'id' => $p->project_id,
                'code' => (string) $p->project_code,
                'title' => CustomerProjectController::titleOf($p->serviceRequest),
                'customer' => $p->serviceRequest->customer?->full_name ?? 'Customer',
                'status' => $this->statusLabel($p->status?->status_name),
                'expenses' => round((float) ($p->expenses_total ?? 0), 2),
                'expenseCount' => (int) $p->expenses_count,
            ])->values()->all(),
            'page' => $paginator->currentPage(),
            'total' => $paginator->total(),
            'pageSize' => self::PAGE_SIZE,
        ];
    }

    /**
     * How many projects each filter holds, in one grouped query (the search is not applied,
     * like the other roles' tables).
     *
     * @return array<string, int>
     */
    public function counts(): array
    {
        $rows = DB::table('projects')
            ->join('project_statuses', 'project_statuses.status_id', '=', 'projects.current_status_id')
            ->select('project_statuses.phase', 'project_statuses.status_name', DB::raw('COUNT(*) as total'))
            ->groupBy('project_statuses.phase', 'project_statuses.status_name')
            ->get();

        $sum = fn (callable $match) => (int) $rows->filter($match)->sum('total');

        return [
            'all' => (int) $rows->sum('total'),
            'planning' => $sum(fn ($r) => $r->phase === ProjectStatus::PHASE_PLANNING),
            'execution' => $sum(fn ($r) => $r->phase === ProjectStatus::PHASE_EXECUTION),
            'completed' => $sum(fn ($r) => $r->status_name === ProjectStatus::COMPLETED),
            'cancelled' => $sum(fn ($r) => $r->status_name === ProjectStatus::CANCELLED),
        ];
    }

    /**
     * The folder's header and summary strip.
     *
     * @return array<string, mixed>
     */
    public function header(Project $project): array
    {
        $project->loadMissing([
            'status:status_id,status_name',
            'serviceRequest:service_request_id,customer_id,event_type_id,request_type,project_title,start_date,end_date',
            'serviceRequest.customer:customer_id,first_name,middle_name,last_name',
            'serviceRequest.eventType:event_type_id,event_type_name',
        ]);
        $request = $project->serviceRequest;

        // Bills cancelled with an unpaid reservation fee are left out: nothing is owed on them.
        $bills = $project->billings()
            ->select(['billing_id', 'project_id', 'amount', 'status'])
            ->where('status', '!=', Billing::STATUS_OVERDUE)
            ->withExists(['payments as has_verified_payment' => fn ($q) => $q->where('status', Payment::STATUS_VERIFIED)])
            ->get();
        $paid = $bills->filter(fn (Billing $b) => $b->status === Billing::STATUS_PAID || $b->has_verified_payment);

        return [
            'id' => $project->project_id,
            'code' => (string) $project->project_code,
            'title' => CustomerProjectController::titleOf($request),
            'customer' => $request->customer?->full_name ?? 'Customer',
            'status' => $this->statusLabel($project->status?->status_name),
            'startDate' => $request->start_date?->toDateString(),
            'endDate' => $request->end_date?->toDateString(),
            'summary' => [
                'billed' => round((float) $bills->sum('amount'), 2),
                'billCount' => $bills->count(),
                'collected' => round((float) $paid->sum('amount'), 2),
                'balance' => round((float) $bills->diff($paid)->sum('amount'), 2),
            ],
        ];
    }

    /**
     * Every expense of the project, archived ones included, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function expenses(Project $project): array
    {
        return $project->expenses()
            ->select(['expense_id', 'project_id', 'expense_type', 'amount', 'expense_date', 'description', 'receipt_file_name', 'receipt_file_path', 'recorded_by', 'recorded_at', 'archived_at'])
            ->with('recorder:id,name')
            ->orderByDesc('expense_date')
            ->orderByDesc('expense_id')
            ->get()
            ->map(fn (ProjectExpense $e) => [
                'id' => $e->expense_id,
                'date' => $e->expense_date->toDateString(),
                'category' => $e->expense_type->value,
                'categoryLabel' => $e->expense_type->label(),
                'amount' => (float) $e->amount,
                'description' => $e->description,
                'receipt' => $e->receipt_file_path
                    ? ['name' => $e->receipt_file_name, 'url' => route('project-expenses.receipt', $e->expense_id)]
                    : null,
                'recordedAt' => $e->recorded_at->toDateString(),
                'recordedBy' => $e->recorder?->name ?? 'Deleted user',
                'archived' => $e->isArchived(),
            ])->all();
    }

    /**
     * The project's bills and their payments, read-only.
     *
     * @return list<array<string, mixed>>
     */
    public function bills(Project $project): array
    {
        return $project->billings()
            ->with(['payments' => fn ($q) => $q->orderBy('payment_id')])
            ->orderBy('billing_id')
            ->get()
            ->map(fn (Billing $b) => [
                'id' => $b->billing_id,
                'title' => $this->billings->title($b),
                'kind' => $this->billings->kind($b),
                'amount' => (float) $b->amount,
                'dueDate' => $b->due_date->toDateString(),
                'state' => $this->billings->state($b),
                'payments' => $b->payments->map(fn (Payment $pay) => [
                    'id' => $pay->payment_id,
                    'method' => FinancialReports::methodLabel($pay->payment_method),
                    'reference' => $pay->payment_method === Payment::METHOD_CASH ? null : $pay->payment_reference,
                    'amount' => (float) $pay->amount_paid,
                    'paidOn' => $pay->payment_date->toDateString(),
                    'status' => $pay->status,
                    'receiptUrl' => $pay->receipt_file_path ? route('bookkeeper.payments.receipt', $pay->payment_id) : null,
                ])->values()->all(),
            ])->all();
    }

    /** @return list<array{value: string, label: string}> */
    public function categories(): array
    {
        return ExpenseType::options();
    }

    private function statusLabel(?string $status): string
    {
        return PmProjectController::STATUS_NAMES[$status] ?? (string) $status;
    }

    private function applyFilter(Builder $query, string $filter): void
    {
        match ($filter) {
            'planning' => $query->whereHas('status', fn ($q) => $q->where('phase', ProjectStatus::PHASE_PLANNING)),
            'execution' => $query->whereHas('status', fn ($q) => $q->where('phase', ProjectStatus::PHASE_EXECUTION)),
            'completed' => $query->whereHas('status', fn ($q) => $q->where('status_name', ProjectStatus::COMPLETED)),
            'cancelled' => $query->whereHas('status', fn ($q) => $q->where('status_name', ProjectStatus::CANCELLED)),
            default => null,
        };
    }

    /** Matches the code, a custom project's title, the event type or the customer's name. */
    private function applySearch(Builder $query, string $search): void
    {
        $term = mb_strtolower(trim($search));

        if ($term === '') {
            return;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';

        $query->where(fn (Builder $q) => $q
            ->whereRaw('LOWER(project_code) LIKE ?', [$like])
            ->orWhereHas('serviceRequest', fn ($r) => $r
                ->whereRaw('LOWER(project_title) LIKE ?', [$like])
                ->orWhereHas('eventType', fn ($t) => $t->whereRaw('LOWER(event_type_name) LIKE ?', [$like]))
                ->orWhereHas('customer', fn ($c) => $c
                    ->whereRaw('LOWER(first_name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(last_name) LIKE ?', [$like])
                    ->orWhereRaw("LOWER(first_name || ' ' || last_name) LIKE ?", [$like]))));
    }
}

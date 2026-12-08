<?php

namespace App\Services;

use App\Http\Controllers\Bookkeeper\ExpenseController;
use App\Models\Billing;
use App\Models\Payment;
use App\Models\Project;
use App\Models\ProjectExpense;
use App\Models\ProjectStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The Bookkeeper's numbers (backlog #37, #38): money in = verified customer payments,
 * money out = recorded project expenses (archived ones are left out).
 */
class BookkeeperFinance
{
    private const BILLING_LABELS = [
        Billing::TYPE_RESERVATION_FEE => 'Reservation fee',
        Billing::TYPE_FINAL_BILLING => 'Final billing',
        Billing::TYPE_ADDITIONAL_CHARGE => 'Additional charge',
    ];

    private const METHOD_LABELS = [
        Payment::METHOD_QR_PH => 'QR Ph',
        Payment::METHOD_CASH => 'Cash',
        Payment::METHOD_CHEQUE => 'Cheque',
    ];

    /**
     * Every payment and expense, oldest first.
     *
     * @return Collection<int, array{id: string, date: string, description: string, project: string, category: string, amount: float, type: 'income'|'expense'}>
     */
    public function transactions(): Collection
    {
        $expenses = ProjectExpense::active()
            ->with('project.serviceRequest.eventType')
            ->get()
            ->map(fn (ProjectExpense $e) => [
                'id' => 'e'.$e->expense_id,
                'date' => $e->expense_date->toDateString(),
                'description' => $e->description,
                'project' => ExpenseController::projectLabel($e->project),
                'category' => $e->expense_type->label(),
                'amount' => (float) $e->amount,
                'type' => 'expense',
            ]);

        $payments = Payment::query()
            ->where('status', Payment::STATUS_VERIFIED)
            ->with('billing.project.serviceRequest.eventType')
            ->get()
            ->map(fn (Payment $p) => [
                'id' => 'p'.$p->payment_id,
                'date' => $p->payment_date->toDateString(),
                'description' => (self::BILLING_LABELS[$p->billing?->billing_type] ?? 'Payment')
                    .' payment ('.(self::METHOD_LABELS[$p->payment_method] ?? $p->payment_method).')',
                'project' => ExpenseController::projectLabel($p->billing?->project),
                'category' => 'Payment',
                'amount' => (float) $p->amount_paid,
                'type' => 'income',
            ]);

        return $expenses->concat($payments)->sortBy('date')->values();
    }

    /** Everything the Bookkeeper dashboard shows. @return array<string, mixed> */
    public function dashboard(): array
    {
        $transactions = $this->transactions();
        $now = Carbon::now('Asia/Manila');
        $thisMonth = $now->format('Y-m');
        $inMonth = fn (string $month) => $transactions->filter(fn ($t) => str_starts_with($t['date'], $month));
        $sum = fn (Collection $rows, string $type) => round($rows->where('type', $type)->sum('amount'), 2);

        // Cash flow for the last 6 months, this month included.
        $cashFlow = collect(range(5, 0))->map(function (int $back) use ($now, $inMonth, $sum) {
            $month = $now->copy()->startOfMonth()->subMonths($back);
            $rows = $inMonth($month->format('Y-m'));

            return ['month' => $month->format('M Y'), 'cashIn' => $sum($rows, 'income'), 'cashOut' => $sum($rows, 'expense')];
        })->values();

        $monthRows = $inMonth($thisMonth);
        $monthExpenses = $sum($monthRows, 'expense');
        $categories = $monthRows->where('type', 'expense')->groupBy('category')
            ->map(fn (Collection $rows, string $name) => [
                'name' => $name,
                'amount' => round($rows->sum('amount'), 2),
                'percentage' => $monthExpenses > 0 ? (int) round($rows->sum('amount') / $monthExpenses * 100) : 0,
            ])->sortByDesc('amount')->values();

        $projects = $this->projects();
        $outstanding = $projects->filter(fn ($p) => $p['balance'] > 0)->sortByDesc('balance')->values();

        return [
            'monthLabel' => $now->format('F Y'),
            // "Needs your attention" on the dashboard.
            'todo' => [
                'missingReceipts' => ProjectExpense::active()->whereNull('receipt_file_path')->count(),
                'expensesThisMonth' => $monthRows->where('type', 'expense')->count(),
                'largestExpense' => $transactions->where('type', 'expense')->sortByDesc('amount')->first(),
            ],
            'stats' => [
                'cashIn' => $sum($monthRows, 'income'),
                'cashOut' => $monthExpenses,
                'net' => round($sum($monthRows, 'income') - $monthExpenses, 2),
                'outstanding' => round($outstanding->sum('balance'), 2),
                'outstandingCount' => $outstanding->count(),
            ],
            'cashFlow' => $cashFlow,
            'categories' => $categories,
            'projects' => $projects->values(),
            'outstandingBalances' => $outstanding->take(5)->values(),
            'transactions' => $transactions->sortByDesc('date')->take(10)->values(),
        ];
    }

    /** Billed / paid / expenses per project (projects with any billing or expense). */
    private function projects(): Collection
    {
        return Project::query()
            ->where(fn ($q) => $q->whereHas('billings')->orWhereHas('expenses', fn ($e) => $e->whereNull('archived_at')))
            ->with(['status', 'serviceRequest.eventType', 'billings.payments', 'expenses' => fn ($e) => $e->whereNull('archived_at')])
            ->get()
            ->map(function (Project $p) {
                $billed = round((float) $p->billings->sum('amount'), 2);
                $paid = round((float) $p->billings->flatMap->payments->where('status', Payment::STATUS_VERIFIED)->sum('amount_paid'), 2);
                $expenses = round((float) $p->expenses->sum('amount'), 2);
                $nextDue = $p->billings->where('status', '!=', Billing::STATUS_PAID)->sortBy('due_date')->first()?->due_date;

                return [
                    'id' => $p->project_id,
                    'name' => ExpenseController::projectLabel($p),
                    'code' => (string) $p->project_code,
                    'eventDate' => $p->serviceRequest?->start_date?->toDateString(),
                    'status' => $p->status?->status_name === ProjectStatus::COMPLETED ? 'Completed' : 'Ongoing',
                    'billed' => $billed,
                    'paid' => $paid,
                    'expenses' => $expenses,
                    'net' => round($paid - $expenses, 2),
                    'balance' => max(0, round($billed - $paid, 2)),
                    'paidPercent' => $billed > 0 ? (int) round($paid / $billed * 100) : 0,
                    'nextDue' => $nextDue?->toDateString(),
                ];
            });
    }
}
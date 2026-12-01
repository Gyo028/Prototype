<?php

namespace App\Http\Controllers\Bookkeeper;

use App\Http\Controllers\Controller;
use App\Services\BookkeeperFinance;
use Inertia\Inertia;
use Inertia\Response;

/** Backlog #38: generate and export financial reports (cash flow statement, cost summary). */
class FinancialReportController extends Controller
{
    public function index(BookkeeperFinance $finance): Response
    {
        $transactions = $finance->transactions();

        return Inertia::render('bookkeeper/financial_reports', [
            'transactions' => $transactions,
            'projects' => $transactions->pluck('project')->unique()->sort()->values(),
        ]);
    }
}
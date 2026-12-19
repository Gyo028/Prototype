<?php

namespace App\Http\Controllers\Bookkeeper;

use App\Http\Controllers\Controller;
use App\Http\Requests\Bookkeeper\ExpenseRequest;
use App\Models\Project;
use App\Models\ProjectExpense;
use App\Services\ProjectExpenses;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Records, edits, archives and restores a project's expenses from its folder.
 * The project comes from the folder, so an expense always stays on it.
 * Every change is logged by ProjectExpenses.
 */
class ExpenseController extends Controller
{
    public function __construct(private ProjectExpenses $expenses) {}

    public function store(ExpenseRequest $request, Project $project): RedirectResponse
    {
        $this->expenses->record(
            [...$request->validated(), 'project_id' => $project->project_id],
            $request->file('receipt'),
            $request->user(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Expense recorded.']);

        return to_route('bookkeeper.projects.show', $project);
    }

    public function update(ExpenseRequest $request, Project $project, ProjectExpense $expense): RedirectResponse
    {
        abort_if($expense->isArchived(), 422, 'Restore the expense before editing it.');

        $this->expenses->update($expense, $request->validated(), $request->file('receipt'), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Expense updated.']);

        return to_route('bookkeeper.projects.show', $project);
    }

    public function archive(Request $request, Project $project, ProjectExpense $expense): RedirectResponse
    {
        $this->expenses->archive($expense, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Expense archived. It no longer counts in totals.']);

        return to_route('bookkeeper.projects.show', $project);
    }

    public function restore(Request $request, Project $project, ProjectExpense $expense): RedirectResponse
    {
        $this->expenses->restore($expense, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Expense restored.']);

        return to_route('bookkeeper.projects.show', $project);
    }
}

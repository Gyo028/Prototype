<?php

namespace App\Http\Controllers\Bookkeeper;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\BookkeeperProjects;
use App\Services\ProjectExpenses;
use App\Services\ReservationFees;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Bookkeeper > Projects: the table of every project, and each project's folder with its
 * expenses (recorded here) and its bills and payments (read-only).
 */
class ProjectController extends Controller
{
    public function __construct(
        private readonly BookkeeperProjects $projects,
        private readonly ProjectExpenses $expenses,
    ) {}

    public function index(Request $request): Response
    {
        $search = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        $filter = in_array($request->query('filter'), BookkeeperProjects::FILTERS, true) ? (string) $request->query('filter') : 'all';

        return Inertia::render('bookkeeper/projects', [
            'list' => fn () => $this->projects->page($search, $filter, $request->integer('page', 1)),
            'counts' => fn () => $this->projects->counts(),
            'query' => ['q' => $search, 'filter' => $filter],
        ]);
    }

    public function show(Project $project, ReservationFees $fees): Response
    {
        return Inertia::render('bookkeeper/project-show', [
            'project' => fn () => $this->projects->header($project),
            'expenses' => fn () => $this->projects->expenses($project),
            // Loaded only when the Bills & payments tab opens.
            'bills' => Inertia::optional(function () use ($project, $fees) {
                // An unpaid reservation fee past its due date is settled first, as on the other roles' pages.
                $fees->cancelOverdue($project->loadMissing('serviceRequest:service_request_id,customer_id')->serviceRequest->customer_id);

                return $this->projects->bills($project);
            }),
            'categories' => $this->projects->categories(),
            'today' => $this->expenses->today()->toDateString(),
            'receiptRules' => [
                'maxMb' => (int) config('expenses.receipt.max_mb', 5),
                'types' => config('expenses.receipt.mimes'),
            ],
        ]);
    }
}

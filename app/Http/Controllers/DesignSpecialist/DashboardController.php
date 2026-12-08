<?php

namespace App\Http\Controllers\DesignSpecialist;

use App\Http\Controllers\Controller;
use App\Models\DesignProposal;
use App\Models\Project;
use App\Models\ProjectStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** The Design Specialist's dashboard, built from their assigned projects. */
class DashboardController extends Controller
{
    /** How many days ahead counts as an "upcoming deadline". */
    private const UPCOMING_DAYS = 30;

    /** designState() key → the dashboard's badge (see pages/design-specialist/dashboard.tsx). */
    private const STATUS = [
        'new' => 'new',
        'revision_pm' => 'revision_pm',
        'revision_customer' => 'revision_customer',
        'pm_review' => 'in_review',
        'customer_review' => 'in_review',
    ];

    public function index(Request $request): Response
    {
        $employee = ProjectController::employee($request);
        $today = Carbon::today('Asia/Manila');

        $projects = ProjectController::assignedTo($employee)
            ->with('status', 'projectManager', 'serviceRequest.eventType', 'serviceRequest.customer', 'designProposals')
            ->get()
            ->map(fn ($p) => ['project' => $p, 'state' => ProjectController::designState($p)]);

        $designing = $projects->filter(fn ($x) => $x['project']->status->status_name === ProjectStatus::DESIGNING);
        $count = fn (array $keys) => $designing->filter(fn ($x) => in_array($x['state']['key'], $keys, true))->count();
        $name = fn (Project $p) => $p->serviceRequest->isCustom()
            ? (string) $p->serviceRequest->project_title
            : ($p->serviceRequest->eventType?->event_type_name ?? 'Event');
        $upcoming = $designing
            ->filter(fn ($x) => $x['project']->serviceRequest->start_date->between($today, $today->copy()->addDays(self::UPCOMING_DAYS)))
            ->sortBy(fn ($x) => $x['project']->serviceRequest->start_date);

        return Inertia::render('design-specialist/dashboard', [
            'userName' => $employee->full_name,
            'stats' => [
                'activeAssignments' => $designing->count(),
                'completed' => $projects->count() - $designing->count(),
                'revisionRequests' => $count(['revision_pm', 'revision_customer']),
                'revisionsFromPm' => $count(['revision_pm']),
                'revisionsFromCustomer' => $count(['revision_customer']),
                'awaitingReview' => $count(['pm_review', 'customer_review']),
                'toStart' => $count(['new']),
                'upcomingDeadlines' => $upcoming->count(),
                'upcomingDays' => self::UPCOMING_DAYS,
            ],
            // Every active project, with who asked for a revision and when.
            'actionItems' => $designing
                ->filter(fn ($x) => isset(self::STATUS[$x['state']['key']]))
                ->sortBy(fn ($x) => $x['project']->serviceRequest->start_date)
                ->map(fn ($x) => [
                    'id' => $x['project']->project_id,
                    'code' => (string) $x['project']->project_code,
                    'name' => $name($x['project']),
                    'eventDate' => $x['project']->serviceRequest->start_date->toDateString(),
                    'dueDate' => $x['project']->serviceRequest->start_date->toDateString(), // no separate design deadline column
                    'status' => self::STATUS[$x['state']['key']],
                    'stateLabel' => $x['state']['label'],
                    'requestedBy' => $x['state']['by'],
                    'requestedAt' => $x['state']['at'],
                    'message' => $x['state']['remarks'],
                ])->values(),
            'upcomingEvents' => $upcoming->take(5)->map(fn ($x) => [
                'id' => $x['project']->project_id,
                'name' => $name($x['project']),
                'venue' => (string) $x['project']->serviceRequest->venue,
                'eventDate' => $x['project']->serviceRequest->start_date->toDateString(),
            ])->values(),
            // Mini calendar: each project's event date(s) and the day it was assigned to this designer.
            'calendarEvents' => $projects->flatMap(function ($x) use ($name) {
                $p = $x['project'];
                $r = $p->serviceRequest;
                $items = [[
                    'date' => $r->start_date->toDateString(),
                    'endDate' => $r->end_date?->toDateString(),
                    'projectId' => $p->project_id,
                    'name' => $name($p),
                    'venue' => (string) $r->venue,
                    'kind' => 'event',
                ]];
                if ($p->design_assigned_at) {
                    $items[] = [
                        'date' => $p->design_assigned_at->timezone('Asia/Manila')->toDateString(),
                        'endDate' => null,
                        'projectId' => $p->project_id,
                        'name' => $name($p),
                        'venue' => (string) $r->venue,
                        'kind' => 'assigned',
                    ];
                }

                return $items;
            })->values(),
            'recentUpdates' => self::notifications($projects->pluck('project'), $name),
        ]);
    }

    /**
     * What happened on your projects, newest first: the Project Manager assigned you,
     * or the Project Manager / customer approved or sent back a design.
     *
     * @return list<array{id: int, kind: string, text: string, createdAt: string}>
     */
    private static function notifications($projects, \Closure $name): array
    {
        $items = [];
        $add = function (string $kind, string $text, $at) use (&$items) {
            if ($at) {
                $items[] = ['kind' => $kind, 'text' => $text, 'createdAt' => $at->toIso8601String(), 'sort' => $at->getTimestamp()];
            }
        };

        foreach ($projects as $p) {
            $title = $name($p);
            $pm = $p->projectManager?->full_name ?? 'The Project Manager';
            $customer = $p->serviceRequest?->customer?->full_name ?? 'The customer';

            $add('assigned', "{$pm} assigned you to {$title}.", $p->design_assigned_at);

            foreach ($p->designProposals->where('status', DesignProposal::STATUS_SUBMITTED) as $d) {
                $v = "version {$d->version_number} of {$title}";

                if ($d->pm_review_decision === DesignProposal::APPROVED) {
                    $add('approved', "{$pm} approved {$v}. It's now with the customer.", $d->pm_reviewed_at);
                } elseif ($d->pm_review_decision === DesignProposal::REVISION_REQUESTED) {
                    $add('revision', "{$pm} sent back {$v}".($d->pm_remarks ? ': "'.Str::limit($d->pm_remarks, 80).'"' : '.'), $d->pm_reviewed_at);
                }

                if ($d->customer_decision === DesignProposal::APPROVED) {
                    $add('approved', "{$customer} approved {$v}.", $d->decision_date);
                } elseif ($d->customer_decision === DesignProposal::REVISION_REQUESTED) {
                    $add('revision', "{$customer} asked for changes to {$v}".($d->customer_remarks ? ': "'.Str::limit($d->customer_remarks, 80).'"' : '.'), $d->decision_date);
                }
            }
        }

        usort($items, fn ($a, $b) => $b['sort'] <=> $a['sort']);

        return array_map(
            fn ($item, $i) => ['id' => $i + 1, 'kind' => $item['kind'], 'text' => $item['text'], 'createdAt' => $item['createdAt']],
            array_slice($items, 0, 8),
            array_keys(array_slice($items, 0, 8)),
        );
    }
}
<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ProjectManager\ServiceRequestController as PmServiceRequestController;
use App\Models\Project;
use App\Services\OwnerProjects;
use App\Services\ProjectManagerLists;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Owner > Projects: the Project Manager's Projects table with who handles each project,
 * and a read-only page per project laid out like the customer's (OwnerProjects).
 *
 * The project page sends the header, the steps and the current step's details with the
 * page; the other steps' details come right after it (deferred), as on the customer's.
 */
class ProjectController extends Controller
{
    public function index(ProjectManagerLists $lists): Response
    {
        return Inertia::render('owner/projects', ['projects' => $lists->projects(forOwner: true)]);
    }

    public function show(Project $project, OwnerProjects $owner): Response
    {
        $page = $owner->page($project);
        $now = OwnerProjects::PARTS[$page['currentStep']] ?? [];

        $parts = collect(['consultation', 'siteAssessment', 'proposal', 'contract', 'bills', 'execution'])
            ->mapWithKeys(function (string $part) use ($owner, $project, $now) {
                $load = fn () => $owner->{$part}($project);

                return [$part => in_array($part, $now, true) ? $load() : Inertia::defer($load)];
            })
            ->all();

        return Inertia::render('owner/project-show', $page + $parts);
    }

    /** "View project details": the original request, read-only. */
    public function request(Project $project): Response
    {
        return Inertia::render('owner/project-request', [
            ...PmServiceRequestController::pageData($project->serviceRequest, '/owner/requests'),
            'backTo' => ['href' => "/owner/projects/{$project->project_id}", 'label' => (string) $project->project_code],
        ]);
    }
}

<?php

use App\Enums\Role;
use App\Models\Project;
use App\Models\ServiceRequest;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ProposalDemoSeeder;
use Illuminate\Support\Facades\Storage;

/*
 * The Proposal step demo projects are added on top of the sample data, once.
 */

beforeEach(function () {
    $this->withoutVite();
    Storage::fake();
    $this->seed(DatabaseSeeder::class);
});

test('the demo adds 8 projects and a second Design Specialist, once', function () {
    $before = Project::count();

    $this->seed(ProposalDemoSeeder::class);
    $this->seed(ProposalDemoSeeder::class); // the second run adds nothing

    expect(Project::count())->toBe($before + 8)
        ->and(User::where('email', 'designer2@example.com')->exists())->toBeTrue();
});

test('each demo project opens on the Project Manager\'s page', function () {
    $this->seed(ProposalDemoSeeder::class);
    $pm = User::where('email', Role::ProjectManager->value.'@example.com')->firstOrFail();

    $ids = ServiceRequest::where('project_description', 'like', 'Proposal step demo%')
        ->with('project')->get()->pluck('project.project_id');

    expect($ids)->toHaveCount(8);
    foreach ($ids as $id) {
        $this->actingAs($pm)->get(route('project-manager.projects.show', $id))->assertOk();
    }
});

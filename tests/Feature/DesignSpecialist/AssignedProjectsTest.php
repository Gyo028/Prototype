<?php

use App\Enums\Role;
use App\Models\Customer;
use App\Models\DesignProposal;
use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\EventType;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\ServiceRequest;
use App\Models\User;
use Database\Seeders\ServiceAssetSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Design Specialist > Assigned Projects.
 * No dashboard; the table lists only the projects assigned to the signed-in
 * Design Specialist, with the design status taken from the newest submitted proposal.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(ServiceAssetSeeder::class);

    $this->designerUser = User::factory()->create(['role' => Role::DesignSpecialist]);
    $this->designer = dsEmployee($this->designerUser, 'Design Specialist', 'Bianca', 'Cruz');
    $this->manager = dsEmployee(User::factory()->create(['role' => Role::ProjectManager]), 'Project Manager', 'Paolo', 'Reyes');

    $this->customer = Customer::create([
        'user_id' => User::factory()->create(['role' => Role::Customer])->id,
        'first_name' => 'Andrea',
        'last_name' => 'Santos',
        'contact_number' => '09171234567',
    ]);
});

function dsEmployee(User $user, string $position, string $first, string $last): Employee
{
    return Employee::create([
        'user_id' => $user->id,
        'position_id' => EmployeePosition::where('position_name', $position)->value('position_id'),
        'first_name' => $first,
        'last_name' => $last,
        'contact_number' => '0918'.random_int(1000000, 9999999),
        'email' => strtolower($first).random_int(100, 999).'@example.com',
        'employee_status' => Employee::STATUS_ACTIVE,
    ]);
}

function dsProject($test, ?int $designerId, array $extra = []): Project
{
    $request = ServiceRequest::create([
        'customer_id' => $test->customer->customer_id,
        'request_type' => ServiceRequest::TYPE_STANDARD,
        'event_type_id' => EventType::where('event_type_name', 'Wedding')->value('event_type_id'),
        'request_date' => now()->toDateString(),
        'start_date' => now()->addMonths(3)->toDateString(),
        'end_date' => now()->addMonths(3)->toDateString(),
        'event_start_time' => '14:00:00',
        'event_end_time' => '22:00:00',
        'venue' => 'Grand Palace Events Hall, Quezon City',
        'guest_count' => 150,
        'budget_min' => 100000,
        'budget_max' => 250000,
        'request_status' => ServiceRequest::STATUS_APPROVED,
        'reviewed_at' => now(),
    ]);

    return Project::create(array_merge([
        'service_request_id' => $request->service_request_id,
        'project_manager_id' => $test->manager->employee_id,
        'design_specialist_id' => $designerId,
        'design_assigned_at' => $designerId ? now()->subDays(3) : null,
        'current_status_id' => ProjectStatus::idFor(ProjectStatus::DESIGNING),
        'customer_proceed_decision' => Project::DECISION_PROCEED,
        'ocular_visit_required' => false,
    ], $extra));
}

function dsProposal(Project $project, Employee $designer, int $version, array $decisions = []): DesignProposal
{
    return DesignProposal::create(array_merge([
        'project_id' => $project->project_id,
        'design_specialist_id' => $designer->employee_id,
        'version_number' => $version,
        'quotation_amount' => 150000,
        'status' => DesignProposal::STATUS_SUBMITTED,
        'submitted_at' => now()->subDay(),
    ], $decisions));
}

function dsList($test)
{
    return $test->actingAs($test->designerUser)->get(route('design-specialist.projects'));
}

test('the Design Specialist lands on Assigned Projects instead of a dashboard', function () {
    expect(Role::DesignSpecialist->homeRoute())->toBe('design-specialist.projects');

    $this->actingAs($this->designerUser)->get('/design-specialist')
        ->assertRedirect(route('design-specialist.projects'));
});

test('only the projects assigned to the signed-in Design Specialist are listed', function () {
    $mine = dsProject($this, $this->designer->employee_id, ['design_deadline' => '2027-01-10']);
    $other = dsEmployee(User::factory()->create(['role' => Role::DesignSpecialist]), 'Design Specialist', 'Carlo', 'Diaz');
    dsProject($this, $other->employee_id);
    dsProject($this, null);

    dsList($this)->assertOk()->assertInertia(fn (Assert $page) => $page->component('design-specialist/projects')
        ->has('items', 1)
        ->where('items.0.projectId', $mine->project_id)
        ->where('items.0.title', "Andrea's Wedding")
        ->where('items.0.customer', 'Andrea Santos')
        ->where('items.0.deadline', '2027-01-10')
        ->where('items.0.design.key', 'to_design')
        ->where('items.0.design.needsAction', true));
});

test('an empty list comes back when nothing is assigned', function () {
    dsList($this)->assertOk()->assertInertia(fn (Assert $page) => $page->has('items', 0)->where('employeeMissing', false));
});

test('the deadline is null until the Project Manager sets it', function () {
    dsProject($this, $this->designer->employee_id);

    dsList($this)->assertInertia(fn (Assert $page) => $page->where('items.0.deadline', null));
});

test('the design status follows the newest submitted proposal', function (array $decisions, string $key, string $group, ?string $next) {
    $project = dsProject($this, $this->designer->employee_id);
    dsProposal($project, $this->designer, 1, ['pm_review_decision' => DesignProposal::REVISION_REQUESTED]);
    dsProposal($project, $this->designer, 2, $decisions);

    dsList($this)->assertInertia(fn (Assert $page) => $page
        ->where('items.0.design.key', $key)
        ->where('items.0.design.group', $group)
        ->where('items.0.design.next', $next));
})->with([
    'with the PM' => [[], 'pm_review', 'review', 'With the Project Manager for review · v2'],
    'returned by the PM' => [['pm_review_decision' => 'revision_requested'], 'revision', 'need', 'Revision requested by the Project Manager · v2'],
    'with the Owner' => [['pm_review_decision' => 'approved'], 'owner_review', 'review', 'With the Owner for review · v2'],
    'returned by the Owner' => [['pm_review_decision' => 'approved', 'owner_review_decision' => 'revision_requested'], 'revision', 'need', 'Revision requested by the Owner · v2'],
    'with the customer' => [['pm_review_decision' => 'approved', 'owner_review_decision' => 'approved'], 'customer_review', 'review', 'With the customer for review · v2'],
    'returned by the customer' => [['pm_review_decision' => 'approved', 'owner_review_decision' => 'approved', 'customer_decision' => 'revision_requested'], 'revision', 'need', 'Revision requested by the customer · v2'],
    'approved' => [['pm_review_decision' => 'approved', 'owner_review_decision' => 'approved', 'customer_decision' => 'approved'], 'approved', 'closed', null],
]);

test('a draft does not count as submitted', function () {
    $project = dsProject($this, $this->designer->employee_id);
    dsProposal($project, $this->designer, 1, ['status' => DesignProposal::STATUS_DRAFT, 'submitted_at' => null]);

    dsList($this)->assertInertia(fn (Assert $page) => $page->where('items.0.design.key', 'to_design'));
});

test('a cancelled project is closed', function () {
    dsProject($this, $this->designer->employee_id, ['current_status_id' => ProjectStatus::idFor(ProjectStatus::CANCELLED)]);

    dsList($this)->assertInertia(fn (Assert $page) => $page
        ->where('items.0.design.key', 'cancelled')
        ->where('items.0.design.group', 'closed'));
});

test('a project assigned to someone else cannot be opened', function () {
    $other = dsEmployee(User::factory()->create(['role' => Role::DesignSpecialist]), 'Design Specialist', 'Carlo', 'Diaz');
    $project = dsProject($this, $other->employee_id);

    $this->actingAs($this->designerUser)->get(route('design-specialist.projects.show', $project))->assertNotFound();
});

test('other roles cannot open the Design Specialist pages', function () {
    $this->actingAs(User::factory()->create(['role' => Role::Customer]))
        ->get(route('design-specialist.projects'))
        ->assertForbidden();
});

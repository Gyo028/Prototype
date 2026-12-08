<?php

use App\Enums\Role;
use App\Models\Billing;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\DesignProposal;
use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\EventType;
use App\Models\Payment;
use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;
use App\Models\ServiceRequest;
use App\Models\User;
use Database\Seeders\ServiceAssetSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * The Project Manager's Projects table: one light row per project, newest first, with the
 * next step worked out on the server and flagged when it is the Project Manager's turn.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(ServiceAssetSeeder::class);

    $this->pm = User::factory()->create(['role' => Role::ProjectManager]);
    $this->manager = Employee::create([
        'user_id' => $this->pm->id,
        'position_id' => EmployeePosition::where('position_name', 'Project Manager')->value('position_id'),
        'first_name' => 'Paolo',
        'last_name' => 'Reyes',
        'contact_number' => uniqueMobile(),
        'email' => $this->pm->email,
    ]);
    $designerUser = User::factory()->create(['role' => Role::DesignSpecialist]);
    $this->designer = Employee::create([
        'user_id' => $designerUser->id,
        'position_id' => EmployeePosition::where('position_name', 'Design Specialist')->value('position_id'),
        'first_name' => 'Bianca',
        'last_name' => 'Cruz',
        'contact_number' => uniqueMobile(),
        'email' => $designerUser->email,
    ]);
    $this->customer = Customer::create([
        'user_id' => User::factory()->create(['role' => Role::Customer])->id,
        'first_name' => 'Andrea',
        'last_name' => 'Santos',
        'contact_number' => uniqueMobile(),
    ]);
});

function plProject($test, string $status, array $extra = []): Project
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
        'current_status_id' => ProjectStatus::idFor($status),
        'customer_proceed_decision' => Project::DECISION_PROCEED,
        'ocular_visit_required' => true,
    ], $extra));
}

/** @return array<string, mixed> the row of this project */
function plRow($test, Project $project): array
{
    $rows = [];
    $test->actingAs($test->pm)->get(route('project-manager.projects'))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$rows) {
            $all = $page->toArray();
            $rows = ($all['props'] ?? $all)['projects'];
        });

    return collect($rows)->firstWhere('id', $project->project_id);
}

test('a held consultation without an outcome needs the Project Manager', function () {
    $project = plProject($this, ProjectStatus::CONSULTATION);
    $project->schedules()->create([
        'schedule_type' => ProjectSchedule::TYPE_CONSULTATION,
        'start_datetime' => now()->subDay()->setTime(10, 0),
        'end_datetime' => now()->subDay()->setTime(11, 0),
        'schedule_status' => ProjectSchedule::STATUS_COMPLETED,
        'meeting_mode' => ProjectSchedule::MODE_FACE_TO_FACE,
    ]);

    expect(plRow($this, $project))->toMatchArray(['next' => 'Record the consultation outcome', 'attention' => true, 'status' => 'Consultation']);
});

test('an upcoming face-to-face consultation is shown, but needs nothing yet', function () {
    $project = plProject($this, ProjectStatus::CONSULTATION);
    $project->schedules()->create([
        'schedule_type' => ProjectSchedule::TYPE_CONSULTATION,
        'start_datetime' => now()->addDays(8)->setTime(10, 0),
        'end_datetime' => now()->addDays(8)->setTime(11, 0),
        'schedule_status' => ProjectSchedule::STATUS_CONFIRMED,
        'meeting_mode' => ProjectSchedule::MODE_FACE_TO_FACE,
    ]);

    $row = plRow($this, $project);
    expect($row['attention'])->toBeFalse()->and($row['next'])->toStartWith('Consultation on ');
});

test('a submitted payment needs verifying, whatever the step', function () {
    $project = plProject($this, ProjectStatus::CONSULTATION);
    $bill = Billing::create([
        'project_id' => $project->project_id,
        'amount' => 25000,
        'billing_type' => Billing::TYPE_RESERVATION_FEE,
        'issued_at' => now()->subDay(),
        'due_date' => now()->addDays(6)->toDateString(),
        'status' => Billing::STATUS_ISSUED,
    ]);
    $bill->payments()->create([
        'amount_paid' => 25000,
        'payment_reference' => '5012345678900',
        'payment_date' => now(),
        'submitted_at' => now(),
        'payment_method' => Payment::METHOD_QR_PH,
        'status' => Payment::STATUS_SUBMITTED,
    ]);

    expect(plRow($this, $project))->toMatchArray(['next' => 'Verify the reservation fee payment', 'attention' => true]);
});

test('the design step: assign, review the PM\'s version, or wait for the Owner', function () {
    $project = plProject($this, ProjectStatus::DESIGNING);
    expect(plRow($this, $project))->toMatchArray(['next' => 'Assign a Design Specialist', 'attention' => true]);

    // Assigned: the Project Manager owes a deadline until one is set.
    $project->update(['design_specialist_id' => $this->designer->employee_id, 'design_assigned_at' => now()]);
    expect(plRow($this, $project))->toMatchArray(['next' => 'Set the deadline for the design proposal', 'attention' => true]);
    $project->update(['design_deadline' => now()->addDays(10)->toDateString()]);
    expect(plRow($this, $project)['attention'])->toBeFalse();

    $v1 = DesignProposal::create([
        'project_id' => $project->project_id,
        'design_specialist_id' => $this->designer->employee_id,
        'version_number' => 1,
        'quotation_amount' => 100000,
        'status' => DesignProposal::STATUS_SUBMITTED,
        'submitted_at' => now(),
    ]);
    expect(plRow($this, $project))->toMatchArray(['next' => 'Review version 1 of the design proposal', 'attention' => true, 'status' => 'Proposal']);

    $v1->update(['pm_review_decision' => DesignProposal::APPROVED, 'pm_reviewed_at' => now()]);
    expect(plRow($this, $project))->toMatchArray(['next' => 'Version 1 is with the Owner for review', 'attention' => false]);
});

test('a signed contract needs verifying; a completed project needs nothing', function () {
    $project = plProject($this, ProjectStatus::CONTRACT);
    $project->contracts()->create([
        'version_number' => 1,
        'status' => Contract::STATUS_SIGNED,
        'issued_at' => now()->subDays(2),
        'signed_at' => now()->subDay(),
        'contract_file_path' => 'contract.pdf',
        'contract_data' => [],
    ]);
    expect(plRow($this, $project))->toMatchArray(['next' => 'Verify the signed contract', 'attention' => true, 'status' => 'Contract']);

    $done = plProject($this, ProjectStatus::COMPLETED);
    expect(plRow($this, $done))->toMatchArray(['next' => null, 'attention' => false, 'status' => 'Completed']);
});

test('the rows are light, newest first, and the number of queries does not grow with the projects', function () {
    // Both counts use the same mix (a project with a Design Specialist included), because a
    // relation with nothing to look up skips its query.
    $assigned = ['design_specialist_id' => $this->designer->employee_id, 'design_assigned_at' => now()];
    $older = plProject($this, ProjectStatus::DESIGNING, $assigned);
    $this->travel(1)->hours();
    $newer = plProject($this, ProjectStatus::CONSULTATION);

    $count = function () {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $rows = [];
        $this->actingAs($this->pm)->get(route('project-manager.projects'))
            ->assertInertia(function (Assert $page) use (&$rows) {
                $all = $page->toArray();
                $rows = ($all['props'] ?? $all)['projects'];
            });
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$rows, $queries];
    };

    // Warm-up: the first page load also runs one-time lookups that are cached afterwards.
    $count();

    [$rows, $few] = $count();
    expect(collect($rows)->pluck('id')->all())->toBe([$newer->project_id, $older->project_id])
        ->and(array_keys($rows[0]))->toEqualCanonicalizing(['id', 'code', 'title', 'custom', 'customer', 'startDate', 'endDate', 'status', 'next', 'attention', 'unpaid']);

    foreach (range(1, 5) as $i) {
        plProject($this, $i % 2 ? ProjectStatus::DESIGNING : ProjectStatus::CONSULTATION, $i % 2 ? $assigned : []);
    }
    [, $many] = $count();

    expect($many)->toBe($few);
});

test('a completed project shows its unpaid balance until every bill is paid', function () {
    $project = plProject($this, ProjectStatus::COMPLETED);
    $bill = fn (string $type, float $amount, string $status) => Billing::create([
        'project_id' => $project->project_id,
        'amount' => $amount,
        'billing_type' => $type,
        'issued_at' => now()->subWeek(),
        'due_date' => now()->addWeek()->toDateString(),
        'status' => $status,
    ]);

    $bill(Billing::TYPE_RESERVATION_FEE, 25000, Billing::STATUS_PAID);
    $final = $bill(Billing::TYPE_FINAL_BILLING, 120000, Billing::STATUS_ISSUED);
    $bill(Billing::TYPE_ADDITIONAL_CHARGE, 5000, Billing::STATUS_OVERDUE);

    expect(plRow($this, $project)['status'])->toBe(ProjectStatus::COMPLETED)
        ->and((float) plRow($this, $project)['unpaid'])->toBe(125000.0);

    $final->update(['status' => Billing::STATUS_PAID]);
    expect((float) plRow($this, $project)['unpaid'])->toBe(5000.0);

    Billing::where('project_id', $project->project_id)->update(['status' => Billing::STATUS_PAID]);
    expect(plRow($this, $project)['unpaid'])->toBeNull();
});

test('a completed project with its final bill unpaid needs attention, then shows it overdue', function () {
    $project = plProject($this, ProjectStatus::COMPLETED);
    $final = Billing::create([
        'project_id' => $project->project_id,
        'amount' => 120000,
        'billing_type' => Billing::TYPE_FINAL_BILLING,
        'issued_at' => now()->subWeek(),
        'due_date' => now()->addDay()->toDateString(),
        'status' => Billing::STATUS_ISSUED,
    ]);

    expect(plRow($this, $project))->toMatchArray(['next' => 'Final bill unpaid', 'attention' => true, 'status' => 'Completed']);

    $final->update(['due_date' => now()->subDays(2)->toDateString()]);
    expect(plRow($this, $project))->toMatchArray(['next' => 'Final bill overdue', 'attention' => true]);

    $final->update(['status' => Billing::STATUS_PAID]);
    expect(plRow($this, $project))->toMatchArray(['next' => null, 'attention' => false]);
});

test('a project still in progress has no unpaid line', function () {
    $project = plProject($this, ProjectStatus::DESIGNING);
    Billing::create([
        'project_id' => $project->project_id,
        'amount' => 25000,
        'billing_type' => Billing::TYPE_RESERVATION_FEE,
        'issued_at' => now()->subDay(),
        'due_date' => now()->addDays(6)->toDateString(),
        'status' => Billing::STATUS_ISSUED,
    ]);

    expect(plRow($this, $project)['unpaid'])->toBeNull();
});

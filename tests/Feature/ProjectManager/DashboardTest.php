<?php

use App\Enums\Role;
use App\Models\Billing;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\EventType;
use App\Models\Payment;
use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\ProjectManagerDashboard;
use Database\Seeders\ServiceAssetSeeder;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Project Manager > Dashboard: this week's schedule, the request pipeline (month or
 * quarter), unpaid bills, coming deadlines and ongoing projects by stage.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(ServiceAssetSeeder::class);
    Carbon::setTestNow(Carbon::parse('2026-12-19 08:00', 'Asia/Manila'));

    $this->pm = User::factory()->create(['role' => Role::ProjectManager, 'name' => 'Paolo Reyes']);
    $this->dashboard = app(ProjectManagerDashboard::class);
});

afterEach(fn () => Carbon::setTestNow());

function pdRequest(string $firstName, string $requestDate, string $status = ServiceRequest::STATUS_APPROVED): ServiceRequest
{
    $customer = Customer::create([
        'user_id' => User::factory()->create(['role' => Role::Customer])->id,
        'first_name' => $firstName,
        'last_name' => 'Santos',
        'contact_number' => uniqueMobile(),
    ]);

    return ServiceRequest::create([
        'customer_id' => $customer->customer_id,
        'request_type' => ServiceRequest::TYPE_STANDARD,
        'event_type_id' => EventType::where('event_type_name', 'Wedding')->value('event_type_id'),
        'request_date' => $requestDate,
        'start_date' => '2027-02-14',
        'end_date' => '2027-02-14',
        'event_start_time' => '14:00',
        'event_end_time' => '22:00',
        'venue' => 'Garden Pavilion, Tagaytay',
        'guest_count' => 150,
        'budget_min' => 100000,
        'budget_max' => 250000,
        'request_status' => $status,
    ]);
}

function pdProject(ServiceRequest $request, string $status = ProjectStatus::CONSULTATION): Project
{
    $manager = Employee::query()->first() ?? Employee::create([
        'position_id' => EmployeePosition::where('position_name', 'Project Manager')->value('position_id'),
        'first_name' => 'Paolo',
        'last_name' => 'Reyes',
        'contact_number' => '09181112222',
        'email' => 'pm@example.com',
    ]);

    return Project::create([
        'service_request_id' => $request->service_request_id,
        'project_manager_id' => $manager->employee_id,
        'current_status_id' => ProjectStatus::idFor($status),
    ])->fresh();
}

function pdBill(Project $project, string $type, float $amount, string $dueOn, bool $paid = false): Billing
{
    $bill = Billing::create([
        'project_id' => $project->project_id,
        'amount' => $amount,
        'billing_type' => $type,
        'issued_at' => Carbon::parse($dueOn)->subDays(7),
        'due_date' => $dueOn,
        'status' => $paid ? Billing::STATUS_PAID : Billing::STATUS_ISSUED,
    ]);

    if ($paid) {
        $bill->payments()->create([
            'amount_paid' => $amount,
            'payment_reference' => '7731 0092 1188',
            'payment_date' => Carbon::parse($dueOn)->subDay(),
            'submitted_at' => Carbon::parse($dueOn)->subDay(),
            'payment_method' => Payment::METHOD_QR_PH,
            'status' => Payment::STATUS_VERIFIED,
        ]);
    }

    return $bill;
}

function pdSchedule(Project $project, string $type, string $start, string $end, string $status = ProjectSchedule::STATUS_CONFIRMED, ?string $completedAt = null): ProjectSchedule
{
    return ProjectSchedule::create([
        'project_id' => $project->project_id,
        'schedule_type' => $type,
        'start_datetime' => $start,
        'end_datetime' => $end,
        'schedule_status' => $status,
        'completed_at' => $completedAt,
    ]);
}

/* ---------------- Page and access ---------------- */

test('the dashboard opens with the pipeline on this month and the panels deferred', function () {
    $this->actingAs($this->pm)->get(route('project-manager.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('project-manager/dashboard')
            ->where('name', 'Paolo Reyes')
            ->where('period', ['type' => 'month', 'value' => '2026-12', 'label' => 'December 2026'])
            ->has('periods.month')
            ->has('periods.quarter')
            ->missing('pipeline')
            ->missing('week')
            ->missing('unpaidBills')
            ->missing('deadlines')
            ->missing('ongoing'));
});

test('only the Project Manager can open the dashboard', function () {
    foreach ([Role::Owner, Role::Bookkeeper, Role::Customer] as $role) {
        $this->actingAs(User::factory()->create(['role' => $role]))->get(route('project-manager.dashboard'))->assertForbidden();
    }
});

test('the pipeline period accepts a quarter and falls back to this month', function () {
    expect($this->dashboard->period('quarter', '2026-Q4'))->toBe(['type' => 'quarter', 'value' => '2026-Q4', 'label' => 'Q4 2026'])
        ->and($this->dashboard->period('year', '2026'))->toBe(['type' => 'month', 'value' => '2026-12', 'label' => 'December 2026']);
});

/* ---------------- Request pipeline ---------------- */

test('the pipeline follows the requests received in the period', function () {
    // December: booked with a verified contract; approved but not booked; pending; rejected.
    $booked = pdProject(pdRequest('Andrea', '2026-12-02'), ProjectStatus::FABRICATING);
    pdBill($booked, Billing::TYPE_RESERVATION_FEE, 25000, '2026-12-09', paid: true);
    Contract::create(['project_id' => $booked->project_id, 'version_number' => 1, 'status' => Contract::STATUS_VERIFIED, 'issued_at' => now(), 'contract_file_path' => 'contracts/c1.pdf', 'contract_data' => []]);
    pdProject(pdRequest('Miguel', '2026-12-05'));
    pdRequest('Rico', '2026-12-10', ServiceRequest::STATUS_PENDING);
    pdRequest('Carla', '2026-12-11', ServiceRequest::STATUS_REJECTED);
    // November: not counted in December.
    pdProject(pdRequest('Bea', '2026-11-20'));

    $p = $this->dashboard->pipeline($this->dashboard->period('month', '2026-12'));

    expect($p)->toMatchArray(['received' => 4, 'pending' => 1, 'approved' => 2, 'rejected' => 1, 'booked' => 1, 'contracted' => 1, 'rate' => 50])
        ->and($p['statement'])->toBe('4 requests came in during December 2026. 2 were approved, 1 is booked and 1 has a verified contract, so 50% of approved requests have become booked projects so far. 1 is still waiting for review.');

    $quarter = $this->dashboard->pipeline($this->dashboard->period('quarter', '2026-Q4'));
    expect($quarter['received'])->toBe(5)->and($quarter['approved'])->toBe(3);
});

test('a period without requests says so', function () {
    expect($this->dashboard->pipeline($this->dashboard->period('month', '2026-12'))['statement'])
        ->toBe('No service requests came in during December 2026.');
});

/* ---------------- This week ---------------- */

test('this week lists the next 7 days, with running work under today', function () {
    $project = pdProject(pdRequest('Andrea', '2026-11-01'), ProjectStatus::FABRICATING);
    pdSchedule($project, ProjectSchedule::TYPE_CONSULTATION, '2026-12-20 10:00', '2026-12-20 11:00');
    pdSchedule($project, ProjectSchedule::TYPE_FABRICATION, '2026-12-15 00:00', '2026-12-22 23:59');
    pdSchedule($project, ProjectSchedule::TYPE_EVENT, '2027-01-10 14:00', '2027-01-10 22:00');
    pdSchedule($project, ProjectSchedule::TYPE_OCULAR_VISIT, '2026-12-21 09:00', '2026-12-21 11:00', ProjectSchedule::STATUS_CANCELLED);

    $week = $this->dashboard->week();

    expect(array_column($week, 'date'))->toBe(['2026-12-19', '2026-12-20'])
        ->and($week[0]['items'][0])->toMatchArray(['label' => 'Fabrication', 'continues' => true, 'until' => '2026-12-22'])
        ->and($week[1]['items'][0])->toMatchArray(['label' => 'Consultation', 'time' => '10:00']);
});

/* ---------------- Unpaid bills ---------------- */

test('unpaid bills come overdue first and leave out paid bills and cancelled projects', function () {
    $a = pdProject(pdRequest('Andrea', '2026-11-01'), ProjectStatus::CONTRACT);
    $b = pdProject(pdRequest('Miguel', '2026-11-02'), ProjectStatus::CONSULTATION);
    $cancelled = pdProject(pdRequest('Rico', '2026-11-03'), ProjectStatus::CANCELLED);

    pdBill($a, Billing::TYPE_FINAL_BILLING, 150000, '2026-12-25');
    pdBill($b, Billing::TYPE_RESERVATION_FEE, 20000, '2026-12-16');
    pdBill($a, Billing::TYPE_RESERVATION_FEE, 25000, '2026-11-10', paid: true);
    pdBill($cancelled, Billing::TYPE_RESERVATION_FEE, 10000, '2026-12-01');

    $bills = $this->dashboard->unpaidBills();

    expect($bills['count'])->toBe(2)
        ->and($bills['total'])->toBe(170000.0)
        ->and($bills['shown'][0])->toMatchArray(['type' => 'Reservation fee', 'daysLate' => 3])
        ->and($bills['shown'][1])->toMatchArray(['type' => 'Final bill', 'daysLate' => 0, 'dueDate' => '2026-12-25']);
});

/* ---------------- Coming deadlines ---------------- */

test('deadlines show work targets within 7 days or past due, but not finished work', function () {
    $project = pdProject(pdRequest('Andrea', '2026-11-01'), ProjectStatus::FABRICATING);
    pdSchedule($project, ProjectSchedule::TYPE_FABRICATION, '2026-12-10 00:00', '2026-12-17 23:59');
    pdSchedule($project, ProjectSchedule::TYPE_INSTALLATION, '2026-12-24 00:00', '2026-12-24 23:59');

    $other = pdProject(pdRequest('Miguel', '2026-11-02'), ProjectStatus::FABRICATING);
    pdSchedule($other, ProjectSchedule::TYPE_FABRICATION, '2026-12-01 00:00', '2026-12-12 23:59', completedAt: '2026-12-12 17:00');
    pdSchedule($other, ProjectSchedule::TYPE_INSTALLATION, '2027-01-05 00:00', '2027-01-05 23:59');

    $deadlines = $this->dashboard->deadlines();

    expect($deadlines)->toHaveCount(2)
        ->and($deadlines[0])->toMatchArray(['kind' => 'Fabrication target', 'date' => '2026-12-17', 'overdue' => true])
        ->and($deadlines[1])->toMatchArray(['kind' => 'Installation target', 'date' => '2026-12-24', 'overdue' => false]);
});

/* ---------------- Ongoing projects ---------------- */

test('ongoing projects leave out completed and cancelled ones', function () {
    pdProject(pdRequest('Andrea', '2026-11-01'), ProjectStatus::DESIGNING);
    pdProject(pdRequest('Miguel', '2026-11-02'), ProjectStatus::DESIGNING);
    pdProject(pdRequest('Rico', '2026-11-03'), ProjectStatus::INSTALLING);
    pdProject(pdRequest('Carla', '2026-11-04'), ProjectStatus::COMPLETED);
    pdProject(pdRequest('Bea', '2026-11-05'), ProjectStatus::CANCELLED);

    $ongoing = $this->dashboard->ongoing();

    expect($ongoing['total'])->toBe(3)
        ->and(array_column($ongoing['stages'], 'label'))->toBe(['Consultation', 'Ocular Visit', 'Proposal', 'Contract', 'Fabrication', 'Installation'])
        ->and($ongoing['statement'])->toBe('3 projects are ongoing: 2 in planning and 1 in fabrication or installation. Proposal has the most projects, at 2.');
});

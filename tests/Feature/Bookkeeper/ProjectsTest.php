<?php

use App\Enums\Role;
use App\Models\Billing;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\EventType;
use App\Models\Payment;
use App\Models\Project;
use App\Models\ProjectExpense;
use App\Models\ProjectStatus;
use App\Models\ServiceRequest;
use App\Models\User;
use Database\Seeders\ServiceAssetSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Bookkeeper > Projects: the table of every project (paged, searched and filtered on the
 * server), and the folder's summary strip and read-only Bills & payments tab.
 */

beforeEach(function () {
    $this->withoutVite();
    Storage::fake();
    $this->seed(ServiceAssetSeeder::class);
    Carbon::setTestNow(Carbon::parse('2026-12-13 10:00', 'Asia/Manila'));

    $this->bookkeeper = User::factory()->create(['role' => Role::Bookkeeper, 'name' => 'Bea Bookkeeper']);
});

afterEach(fn () => Carbon::setTestNow());

/** A standard event project for a new customer, at the given status. */
function bkProject(string $firstName, string $status = ProjectStatus::CONSULTATION, string $event = 'Wedding'): Project
{
    $user = User::factory()->create(['role' => Role::Customer]);
    $customer = Customer::create([
        'user_id' => $user->id,
        'first_name' => $firstName,
        'last_name' => 'Santos',
        'contact_number' => uniqueMobile(),
    ]);

    $request = ServiceRequest::create([
        'customer_id' => $customer->customer_id,
        'request_type' => ServiceRequest::TYPE_STANDARD,
        'event_type_id' => EventType::where('event_type_name', $event)->value('event_type_id'),
        'request_date' => '2026-11-01',
        'start_date' => '2027-01-24',
        'end_date' => '2027-01-24',
        'event_start_time' => '14:00',
        'event_end_time' => '22:00',
        'venue' => 'Garden Pavilion, Tagaytay',
        'guest_count' => 150,
        'budget_min' => 100000,
        'budget_max' => 250000,
        'request_status' => ServiceRequest::STATUS_APPROVED,
    ]);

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

function bkExpense(Project $project, float $amount, bool $archived = false): ProjectExpense
{
    return ProjectExpense::create([
        'project_id' => $project->project_id,
        'expense_type' => 'materials',
        'amount' => $amount,
        'expense_date' => '2026-12-10',
        'description' => 'Foam flowers',
        'recorded_at' => now(),
        'archived_at' => $archived ? now() : null,
    ]);
}

function bkBill(Project $project, string $type, float $amount, string $status = Billing::STATUS_ISSUED): Billing
{
    return Billing::create([
        'project_id' => $project->project_id,
        'amount' => $amount,
        'billing_type' => $type,
        'issued_at' => now()->subDays(5),
        'due_date' => now()->addDays(5)->toDateString(),
        'status' => $status,
    ]);
}

function bkPayment(Billing $bill, float $amount, string $status): Payment
{
    return $bill->payments()->create([
        'amount_paid' => $amount,
        'payment_reference' => '0004519',
        'payment_date' => now()->subDay(),
        'submitted_at' => now()->subDay(),
        'payment_method' => Payment::METHOD_CHEQUE,
        'status' => $status,
    ]);
}

/* ---------------- Landing page and access ---------------- */

test('the Bookkeeper has no dashboard and opens on the Projects table', function () {
    $this->actingAs($this->bookkeeper)->get('/bookkeeper')->assertRedirect('/bookkeeper/projects');
});

test('other roles cannot open the Projects table', function (Role $role) {
    $this->actingAs(User::factory()->create(['role' => $role]))->get('/bookkeeper/projects')->assertForbidden();
})->with([Role::Customer, Role::ProjectManager, Role::Owner, Role::DesignSpecialist, Role::TechnicalAdmin]);

/* ---------------- The table ---------------- */

test('every project is listed newest first, with its active expense total', function () {
    $older = bkProject('Andrea');
    $this->travel(1)->minutes();
    $newer = bkProject('Miguel', ProjectStatus::CANCELLED, 'Birthday');
    bkExpense($older, 1500);
    bkExpense($older, 2500);
    bkExpense($older, 9999, archived: true);

    $this->actingAs($this->bookkeeper)->get('/bookkeeper/projects')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('bookkeeper/projects')
            ->has('list.rows', 2)
            ->where('list.rows.0.id', $newer->project_id)
            ->where('list.rows.0.title', "Miguel's Birthday")
            ->where('list.rows.0.status', 'Cancelled')
            ->where('list.rows.0.expenseCount', 0)
            ->where('list.rows.1.title', "Andrea's Wedding")
            ->where('list.rows.1.customer', 'Andrea Santos')
            ->where('list.rows.1.expenses', 4000)
            ->where('list.rows.1.expenseCount', 2)
            ->where('list.total', 2)
            ->where('counts.all', 2)
            ->where('counts.planning', 1)
            ->where('counts.cancelled', 1));
});

test('the table is paged 10 at a time on the server', function () {
    foreach (range(1, 12) as $i) {
        bkProject("Customer{$i}");
    }

    $this->actingAs($this->bookkeeper)->get('/bookkeeper/projects?page=2')
        ->assertInertia(fn (Assert $page) => $page
            ->has('list.rows', 2)
            ->where('list.page', 2)
            ->where('list.total', 12)
            ->where('list.pageSize', 10));
});

test('the search matches the customer, the event type or the code', function () {
    $andrea = bkProject('Andrea');
    bkProject('Miguel', ProjectStatus::CONSULTATION, 'Birthday');

    $this->actingAs($this->bookkeeper)->get('/bookkeeper/projects?q=andrea')
        ->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)->where('list.rows.0.id', $andrea->project_id)->where('query.q', 'andrea'));

    $this->actingAs($this->bookkeeper)->get('/bookkeeper/projects?q=birth')
        ->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)->where('list.rows.0.title', "Miguel's Birthday"));

    $this->actingAs($this->bookkeeper)->get('/bookkeeper/projects?q='.urlencode(strtolower($andrea->project_code)))
        ->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)->where('list.rows.0.id', $andrea->project_id));
});

test('the filter narrows the table by step', function () {
    bkProject('Andrea');
    $fabricating = bkProject('Carla', ProjectStatus::FABRICATING, 'Debut');
    $completed = bkProject('Joanna', ProjectStatus::COMPLETED, 'Corporate');

    $this->actingAs($this->bookkeeper)->get('/bookkeeper/projects?filter=execution')
        ->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)->where('list.rows.0.id', $fabricating->project_id)->where('query.filter', 'execution'));

    $this->actingAs($this->bookkeeper)->get('/bookkeeper/projects?filter=completed')
        ->assertInertia(fn (Assert $page) => $page->has('list.rows', 1)->where('list.rows.0.id', $completed->project_id));

    $this->actingAs($this->bookkeeper)->get('/bookkeeper/projects?filter=unknown')
        ->assertInertia(fn (Assert $page) => $page->has('list.rows', 3)->where('query.filter', 'all'));
});

/* ---------------- The folder ---------------- */

test('the summary strip shows what was billed and collected, leaving out a cancelled reservation fee', function () {
    $project = bkProject('Andrea', ProjectStatus::FABRICATING);
    $fee = bkBill($project, Billing::TYPE_RESERVATION_FEE, 18650, Billing::STATUS_PAID);
    bkPayment($fee, 18650, Payment::STATUS_VERIFIED);
    $final = bkBill($project, Billing::TYPE_FINAL_BILLING, 161850);
    bkPayment($final, 161850, Payment::STATUS_SUBMITTED);
    bkBill($project, Billing::TYPE_ADDITIONAL_CHARGE, 5000, Billing::STATUS_OVERDUE);

    $this->actingAs($this->bookkeeper)->get("/bookkeeper/projects/{$project->project_id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('project.summary.billed', 180500)
            ->where('project.summary.billCount', 2)
            ->where('project.summary.collected', 18650)
            ->where('project.summary.balance', 161850)
            ->where('project.status', 'Fabrication')
            ->where('project.startDate', '2027-01-24'));
});

test('the bills and their payments load only when the tab asks for them', function () {
    $project = bkProject('Andrea', ProjectStatus::FABRICATING);
    $fee = bkBill($project, Billing::TYPE_RESERVATION_FEE, 18650, Billing::STATUS_PAID);
    $payment = bkPayment($fee, 18650, Payment::STATUS_VERIFIED);
    bkBill($project, Billing::TYPE_FINAL_BILLING, 161850);

    $this->actingAs($this->bookkeeper)->get("/bookkeeper/projects/{$project->project_id}")
        ->assertInertia(fn (Assert $page) => $page
            ->missing('bills')
            ->reloadOnly('bills', fn (Assert $reload) => $reload
                ->has('bills', 2)
                ->where('bills.0.title', 'Reservation fee')
                ->where('bills.0.state', 'paid')
                ->where('bills.0.payments.0.method', 'Cheque')
                ->where('bills.0.payments.0.reference', '0004519')
                ->where('bills.0.payments.0.status', 'verified')
                ->where('bills.0.payments.0.receiptUrl', null)
                ->where('bills.1.title', 'Final bill')
                ->where('bills.1.state', 'unpaid')
                ->has('bills.1.payments', 0)));

    expect($payment->fresh()->status)->toBe(Payment::STATUS_VERIFIED);
});

test('the Bookkeeper can open a payment receipt, other roles outside it cannot', function () {
    $project = bkProject('Andrea');
    $payment = bkPayment(bkBill($project, Billing::TYPE_RESERVATION_FEE, 18650), 18650, Payment::STATUS_SUBMITTED);
    Storage::put('payments/receipt.pdf', 'pdf');
    $payment->update(['receipt_file_path' => 'payments/receipt.pdf', 'receipt_file_name' => 'receipt.pdf']);

    $this->actingAs($this->bookkeeper)->get("/bookkeeper/payments/{$payment->payment_id}/receipt")->assertOk();
    $this->actingAs(User::factory()->create(['role' => Role::Customer]))
        ->get("/bookkeeper/payments/{$payment->payment_id}/receipt")
        ->assertForbidden();
});

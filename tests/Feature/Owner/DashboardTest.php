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
use App\Services\FinancialReports;
use App\Services\OwnerDashboard;
use Database\Seeders\ServiceAssetSeeder;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Owner > Dashboard: cash flow, costs, cash in by bill type, collections and projects by
 * stage for a month, quarter or year, each with its statement. The figures must match the
 * Bookkeeper's financial reports (verified payments in, active expenses out).
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(ServiceAssetSeeder::class);
    Carbon::setTestNow(Carbon::parse('2026-12-19 10:00', 'Asia/Manila'));

    $this->owner = User::factory()->create(['role' => Role::Owner, 'name' => 'Lourdes Torrado']);
    $this->wedding = odProject('Andrea', 'Wedding');
    $this->birthday = odProject('Miguel', 'Birthday', ProjectStatus::DESIGNING);
});

afterEach(fn () => Carbon::setTestNow());

function odProject(string $firstName, string $event, string $status = ProjectStatus::FABRICATING): Project
{
    $customer = Customer::create([
        'user_id' => User::factory()->create(['role' => Role::Customer])->id,
        'first_name' => $firstName,
        'last_name' => 'Santos',
        'contact_number' => uniqueMobile(),
    ]);

    $request = ServiceRequest::create([
        'customer_id' => $customer->customer_id,
        'request_type' => ServiceRequest::TYPE_STANDARD,
        'event_type_id' => EventType::where('event_type_name', $event)->value('event_type_id'),
        'request_date' => '2026-09-01',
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

/** A bill issued on $issuedOn; paid (with a verified payment on $paidOn) when $paidOn is given. */
function odBill(Project $project, string $type, float $amount, string $issuedOn, ?string $paidOn = null, ?string $dueOn = null, string $paymentStatus = Payment::STATUS_VERIFIED): Billing
{
    $bill = Billing::create([
        'project_id' => $project->project_id,
        'amount' => $amount,
        'billing_type' => $type,
        'issued_at' => "{$issuedOn} 09:00",
        'due_date' => $dueOn ?? Carbon::parse($issuedOn)->addDays(7)->toDateString(),
        'status' => $paidOn && $paymentStatus === Payment::STATUS_VERIFIED ? Billing::STATUS_PAID : Billing::STATUS_ISSUED,
    ]);

    if ($paidOn) {
        $bill->payments()->create([
            'amount_paid' => $amount,
            'payment_reference' => '7731 0092 1188',
            'payment_date' => "{$paidOn} 10:00",
            'submitted_at' => "{$paidOn} 10:00",
            'payment_method' => Payment::METHOD_QR_PH,
            'status' => $paymentStatus,
        ]);
    }

    return $bill;
}

function odExpense(Project $project, string $type, float $amount, string $date, bool $archived = false): ProjectExpense
{
    return ProjectExpense::create([
        'project_id' => $project->project_id,
        'expense_type' => $type,
        'amount' => $amount,
        'expense_date' => $date,
        'description' => ucfirst($type).' for the project',
        'recorded_at' => now(),
        'archived_at' => $archived ? now() : null,
    ]);
}

/** November and December 2026 payments, bills and expenses. */
function odSampleData($test): void
{
    // November: ₱20,000 in, ₱5,000 out.
    odBill($test->wedding, Billing::TYPE_RESERVATION_FEE, 20000, '2026-11-02', '2026-11-05');
    odExpense($test->wedding, 'materials', 5000, '2026-11-10');

    // December: ₱30,000 in (final bill), ₱10,000 in (reservation fee); ₱4,000 submitted but not verified.
    odBill($test->wedding, Billing::TYPE_FINAL_BILLING, 30000, '2026-12-01', '2026-12-03');
    odBill($test->birthday, Billing::TYPE_RESERVATION_FEE, 10000, '2026-12-02', '2026-12-04');
    odBill($test->wedding, Billing::TYPE_ADDITIONAL_CHARGE, 4000, '2026-12-05', '2026-12-06', dueOn: '2026-12-26', paymentStatus: Payment::STATUS_SUBMITTED);
    // An unpaid bill already past its due date.
    odBill($test->birthday, Billing::TYPE_ADDITIONAL_CHARGE, 6000, '2026-12-06', dueOn: '2026-12-10');

    // December: ₱6,000 out; the archived ₱9,999 is left out.
    odExpense($test->wedding, 'materials', 3000, '2026-12-08');
    odExpense($test->wedding, 'labor', 2000, '2026-12-09');
    odExpense($test->birthday, 'transportation', 1000, '2026-12-10');
    odExpense($test->wedding, 'labor', 9999, '2026-12-11', archived: true);
}

/* ---------------- Page and access ---------------- */

test('the dashboard opens on the current month, with the figures deferred', function () {
    $this->actingAs($this->owner)->get(route('owner.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('owner/dashboard')
            ->where('name', 'Lourdes Torrado')
            ->where('period', ['type' => 'month', 'value' => '2026-12', 'label' => 'December 2026'])
            ->has('periods.month')
            ->missing('finances')
            ->missing('projectStages'));
});

test('only the Owner can open the dashboard', function () {
    foreach ([Role::Bookkeeper, Role::ProjectManager, Role::Customer] as $role) {
        $this->actingAs(User::factory()->create(['role' => $role]))->get(route('owner.dashboard'))->assertForbidden();
    }
});

test('an invalid period falls back to the current month', function () {
    $this->actingAs($this->owner)->get(route('owner.dashboard', ['period_type' => 'week', 'period' => 'x']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('period.value', '2026-12')->where('period.type', 'month'));
});

test('the period list always has the current month, quarter and year', function () {
    $periods = app(OwnerDashboard::class)->periods();

    expect(array_column($periods['month'], 'value'))->toContain('2026-12')
        ->and(array_column($periods['quarter'], 'value'))->toContain('2026-Q4')
        ->and(array_column($periods['year'], 'value'))->toContain('2026');
});

/* ---------------- Figures ---------------- */

test('cash in counts verified payments only and cash out leaves archived expenses out', function () {
    odSampleData($this);

    $f = app(OwnerDashboard::class)->finances(['type' => 'month', 'value' => '2026-12']);

    expect($f['summary']['cashIn'])->toBe(40000.0)
        ->and($f['summary']['cashOut'])->toBe(6000.0)
        ->and($f['summary']['net'])->toBe(34000.0)
        ->and($f['summary']['cashInChange'])->toBe(100)
        ->and($f['summary']['cashOutChange'])->toBe(20)
        ->and($f['previousLabel'])->toBe('November 2026');
});

test('the dashboard totals match the Bookkeeper cash flow statement', function () {
    odSampleData($this);

    $reports = app(FinancialReports::class);
    $range = $reports->range('month', '2026-12');
    $statement = $reports->cashFlow($range['start'], $range['end'], null);
    $f = app(OwnerDashboard::class)->finances(['type' => 'month', 'value' => '2026-12']);

    expect($f['summary']['cashIn'])->toBe($statement['cashIn'])
        ->and($f['summary']['cashOut'])->toBe($statement['cashOut'])
        ->and($f['summary']['net'])->toBe($statement['net']);
});

test('the cash flow chart shows the 6 months up to the period', function () {
    odSampleData($this);

    $trend = app(OwnerDashboard::class)->finances(['type' => 'month', 'value' => '2026-12'])['trend'];

    expect(array_column($trend['months'], 'key'))->toBe(['2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12'])
        ->and($trend['months'][4])->toMatchArray(['cashIn' => 20000.0, 'cashOut' => 5000.0])
        ->and($trend['months'][5])->toMatchArray(['cashIn' => 40000.0, 'cashOut' => 6000.0]);
});

test('a year shows its 12 months', function () {
    $trend = app(OwnerDashboard::class)->finances(['type' => 'year', 'value' => '2026'])['trend'];

    expect($trend['months'])->toHaveCount(12)
        ->and($trend['months'][0]['key'])->toBe('2026-01')
        ->and($trend['label'])->toBe('the 12 months of 2026');
});

test('cash in is split by bill type', function () {
    odSampleData($this);

    $byBill = collect(app(OwnerDashboard::class)->finances(['type' => 'month', 'value' => '2026-12'])['cashInByBill'])->pluck('amount', 'label');

    expect($byBill->all())->toBe(['Reservation fees' => 10000.0, 'Final bills' => 30000.0, 'Additional charges' => 0.0]);
});

test('the collection rate covers bills issued in the period, with unpaid and overdue bills', function () {
    odSampleData($this);

    $c = app(OwnerDashboard::class)->finances(['type' => 'month', 'value' => '2026-12'])['collection'];

    // Issued in December: 30,000 + 10,000 paid; 4,000 waiting for verification and 6,000 overdue, both unpaid.
    expect($c)->toMatchArray([
        'billed' => 50000.0,
        'collected' => 40000.0,
        'unpaid' => 10000.0,
        'unpaidCount' => 2,
        'overdueCount' => 1,
        'rate' => 80,
    ]);
});

test('unpaid bills of cancelled projects are left out of the collection rate', function () {
    $cancelled = odProject('Carla', 'Debut', ProjectStatus::CANCELLED);
    odBill($cancelled, Billing::TYPE_RESERVATION_FEE, 5000, '2026-12-01', dueOn: '2026-12-08');
    odBill($this->wedding, Billing::TYPE_RESERVATION_FEE, 5000, '2026-12-01', '2026-12-02');

    $c = app(OwnerDashboard::class)->finances(['type' => 'month', 'value' => '2026-12'])['collection'];

    expect($c['billed'])->toBe(5000.0)->and($c['rate'])->toBe(100)->and($c['unpaidCount'])->toBe(0);
});

test('projects by stage counts every project where it stands today', function () {
    odProject('Bea', 'Corporate', ProjectStatus::COMPLETED);
    odProject('Rico', 'Debut', ProjectStatus::BOOKED);

    $p = app(OwnerDashboard::class)->projects();
    $counts = collect($p['stages'])->pluck('count', 'label')->all();

    expect($counts)->toMatchArray([
        'Consultation' => 0,
        'Ocular Visit' => 1,
        'Proposal' => 1,
        'Fabrication' => 1,
        'Completed' => 1,
        'Cancelled' => 0,
    ])
        ->and($p['ongoing'])->toBe(3)
        ->and($p['completed'])->toBe(1);
});

/* ---------------- Statements ---------------- */

test('the statements describe the same figures as the charts', function () {
    odSampleData($this);

    $s = app(OwnerDashboard::class)->finances(['type' => 'month', 'value' => '2026-12'])['statements'];

    expect($s['cashFlow'])->toBe('Cash in for December 2026 is ₱40,000, up 100% from November 2026. Expenses came to ₱6,000 (up 20% from November 2026), leaving a net cash flow of ₱34,000, the highest in the 6 months to December 2026. Cash in was higher than cash out in 2 of these 6 months.')
        ->and($s['costs'])->toBe('Materials took the largest share of costs at 50% (₱3,000), followed by labor at 33%. Andrea\'s Wedding ('.$this->wedding->project_code.') had the highest costs, at ₱5,000.')
        ->and($s['cashIn'])->toBe('Final bills brought in 75% of the cash in for December 2026 (₱30,000). Reservation fees made up 25%.')
        ->and($s['collection'])->toBe('80% of the ₱50,000 billed in December 2026 has been collected. ₱10,000 is still unpaid across 2 bills, 1 of which is overdue.');
});

test('a period with no records says so', function () {
    $s = app(OwnerDashboard::class)->finances(['type' => 'month', 'value' => '2026-12'])['statements'];

    expect($s['cashFlow'])->toBe('No payments or expenses were recorded for December 2026.')
        ->and($s['costs'])->toBe('No expenses were recorded for December 2026.')
        ->and($s['cashIn'])->toBe('No payments were recorded for December 2026.')
        ->and($s['collection'])->toBe('No bills were issued in December 2026.');
});

test('with no projects the stage statement says no project records are available', function () {
    Project::query()->delete();

    expect(app(OwnerDashboard::class)->projects()['statement'])->toBe('No project records available.');
});

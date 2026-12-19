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
use Inertia\Testing\AssertableInertia as Assert;
use OpenSpout\Writer\XLSX\Writer;

/*
 * Bookkeeper > Financial Reports: the cash flow statement and the cost summary for a
 * month, quarter or year, on screen and as PDF and Excel downloads.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(ServiceAssetSeeder::class);
    config(['contract.fake_pdf' => true]);
    Carbon::setTestNow(Carbon::parse('2026-12-13 10:00', 'Asia/Manila'));

    $this->bookkeeper = User::factory()->create(['role' => Role::Bookkeeper, 'name' => 'Bea Bookkeeper']);
    $this->wedding = frProject('Andrea', 'Wedding');
    $this->birthday = frProject('Miguel', 'Birthday', ProjectStatus::CANCELLED);
});

afterEach(fn () => Carbon::setTestNow());

function frProject(string $firstName, string $event, string $status = ProjectStatus::FABRICATING): Project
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
        'request_date' => '2026-10-01',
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

function frPayment(Project $project, string $type, float $amount, string $paidOn, string $status = Payment::STATUS_VERIFIED, string $method = Payment::METHOD_QR_PH): Payment
{
    $bill = Billing::create([
        'project_id' => $project->project_id,
        'amount' => $amount,
        'billing_type' => $type,
        'issued_at' => Carbon::parse($paidOn)->subDays(3),
        'due_date' => Carbon::parse($paidOn)->addDays(4)->toDateString(),
        'status' => $status === Payment::STATUS_VERIFIED ? Billing::STATUS_PAID : Billing::STATUS_ISSUED,
    ]);

    return $bill->payments()->create([
        'amount_paid' => $amount,
        'payment_reference' => '7731 0092 1188',
        'payment_date' => "{$paidOn} 10:00",
        'submitted_at' => "{$paidOn} 10:00",
        'payment_method' => $method,
        'status' => $status,
    ]);
}

function frExpense(Project $project, string $type, float $amount, string $date, bool $archived = false): ProjectExpense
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

/** Payments and expenses across October to December 2026. */
function frSampleData($test): void
{
    frPayment($test->wedding, Billing::TYPE_RESERVATION_FEE, 18650, '2026-11-18');
    frPayment($test->wedding, Billing::TYPE_FINAL_BILLING, 161850, '2026-11-25', method: Payment::METHOD_CHEQUE);
    frPayment($test->wedding, Billing::TYPE_ADDITIONAL_CHARGE, 6000, '2026-11-26', Payment::STATUS_SUBMITTED);
    frPayment($test->birthday, Billing::TYPE_RESERVATION_FEE, 5000, '2026-10-05');

    frExpense($test->wedding, 'materials', 14250, '2026-11-12');
    frExpense($test->wedding, 'transportation', 900, '2026-11-22');
    frExpense($test->wedding, 'labor', 9999, '2026-11-23', archived: true);
    frExpense($test->birthday, 'transportation', 750, '2026-10-08');
    frExpense($test->birthday, 'materials', 700, '2026-12-02');
}

function frUrl(array $params): string
{
    return '/bookkeeper/financial-reports?'.http_build_query($params);
}

/* ---------------- Page and access ---------------- */

test('the page lists the periods that have payments or expenses, newest first', function () {
    frSampleData($this);

    $this->actingAs($this->bookkeeper)->get('/bookkeeper/financial-reports')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('bookkeeper/financial_reports')
            ->where('report', null)
            ->where('query', null)
            ->where('periods.month', [
                ['value' => '2026-12', 'label' => 'December 2026'],
                ['value' => '2026-11', 'label' => 'November 2026'],
                ['value' => '2026-10', 'label' => 'October 2026'],
            ])
            ->where('periods.quarter.0.value', '2026-Q4')
            ->where('periods.year', [['value' => '2026', 'label' => '2026']])
            ->has('projects', 2));
});

test('with no payments or expenses there are no periods to pick', function () {
    $this->actingAs($this->bookkeeper)->get('/bookkeeper/financial-reports')
        ->assertInertia(fn (Assert $page) => $page->where('periods', ['month' => [], 'quarter' => [], 'year' => []]));
});

test('other roles cannot open the reports or export them', function (Role $role) {
    $user = User::factory()->create(['role' => $role]);

    $this->actingAs($user)->get('/bookkeeper/financial-reports')->assertForbidden();
    $this->actingAs($user)->get('/bookkeeper/financial-reports/export/pdf?report=cash_flow&period_type=month&period=2026-11')->assertForbidden();
})->with([Role::Customer, Role::ProjectManager, Role::Owner, Role::TechnicalAdmin]);

/* ---------------- Required fields ---------------- */

test('a report cannot be generated without a report type or a period', function (array $params, string $field) {
    $this->actingAs($this->bookkeeper)
        ->from('/bookkeeper/financial-reports')
        ->get(frUrl($params))
        ->assertRedirect('/bookkeeper/financial-reports')
        ->assertSessionHasErrors($field);
})->with([
    'no period' => [['report' => 'cash_flow', 'period_type' => 'month', 'period' => ''], 'period'],
    'no report' => [['period_type' => 'month', 'period' => '2026-11'], 'report'],
    'unknown report' => [['report' => 'profit', 'period_type' => 'month', 'period' => '2026-11'], 'report'],
    'period in the wrong format' => [['report' => 'cash_flow', 'period_type' => 'quarter', 'period' => '2026-11'], 'period'],
    'unknown project' => [['report' => 'cash_flow', 'period_type' => 'month', 'period' => '2026-11', 'project' => 99999], 'project'],
]);

test('an export without a period is refused the same way', function () {
    $this->actingAs($this->bookkeeper)
        ->from('/bookkeeper/financial-reports')
        ->get('/bookkeeper/financial-reports/export/pdf?report=cash_flow&period_type=month')
        ->assertRedirect('/bookkeeper/financial-reports')
        ->assertSessionHasErrors('period');
});

/* ---------------- Cash flow statement ---------------- */

test('the cash flow counts only verified payments and active expenses in the period', function () {
    frSampleData($this);

    $this->actingAs($this->bookkeeper)->get(frUrl(['report' => 'cash_flow', 'period_type' => 'month', 'period' => '2026-11']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('query.report', 'cash_flow')
            ->where('report.title', 'Cash Flow Statement')
            ->where('report.period.label', 'November 2026')
            ->where('report.period.dates', 'Nov 1 – Nov 30, 2026')
            ->where('report.projectLabel', 'All projects')
            ->where('report.generatedBy', 'Bea Bookkeeper')
            ->where('report.data.cashIn', 180500)
            ->where('report.data.cashOut', 15150)
            ->where('report.data.net', 165350)
            ->where('report.data.inCount', 2)
            ->where('report.data.outCount', 2)
            ->where('report.data.transactions.total', 4)
            ->where('report.data.transactions.rows.0.date', '2026-11-25')
            ->where('report.data.transactions.rows.0.description', 'Final bill · Cheque No. 7731 0092 1188')
            ->where('report.data.transactions.rows.0.direction', 'in')
            ->missing('report.fileName'));
});

test('the cash flow can cover a quarter and one project', function () {
    frSampleData($this);

    $this->actingAs($this->bookkeeper)->get(frUrl(['report' => 'cash_flow', 'period_type' => 'quarter', 'period' => '2026-Q4', 'project' => $this->birthday->project_id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('report.period.label', 'Q4 2026 (Oct–Dec)')
            ->where('report.projectLabel', "{$this->birthday->project_code} · Miguel's Birthday")
            ->where('report.data.cashIn', 5000)
            ->where('report.data.cashOut', 1450));
});

test('the transactions are paged on the server', function () {
    foreach (range(1, 10) as $day) {
        frExpense($this->wedding, 'materials', 100, sprintf('2026-11-%02d', $day));
    }

    $this->actingAs($this->bookkeeper)->get(frUrl(['report' => 'cash_flow', 'period_type' => 'month', 'period' => '2026-11', 'page' => 2]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('report.data.transactions.rows', 2)
            ->where('report.data.transactions.page', 2)
            ->where('report.data.transactions.total', 10));
});

/* ---------------- Cost summary ---------------- */

test('the cost summary totals active expenses by category and by project', function () {
    frSampleData($this);

    $this->actingAs($this->bookkeeper)->get(frUrl(['report' => 'cost_summary', 'period_type' => 'year', 'period' => '2026']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('report.period.label', '2026')
            ->where('report.data.total', 16600)
            ->where('report.data.count', 4)
            ->where('report.data.projectCount', 2)
            ->where('report.data.categories.0', ['label' => 'Materials', 'amount' => 14950, 'share' => 90.1])
            ->where('report.data.categories.1', ['label' => 'Transportation', 'amount' => 1650, 'share' => 9.9])
            ->where('report.data.projects.0.title', "Andrea's Wedding")
            ->where('report.data.projects.0.status', 'Fabrication')
            ->where('report.data.projects.0.total', 15150)
            ->where('report.data.projects.1.status', 'Cancelled')
            ->where('report.data.projects.1.total', 1450)
            ->missing('report.data.projects.0.expenses'));
});

/* ---------------- Exports ---------------- */

test('the PDF downloads with a name that says what it holds', function (string $report, string $name) {
    frSampleData($this);

    $this->actingAs($this->bookkeeper)
        ->get("/bookkeeper/financial-reports/export/pdf?report={$report}&period_type=month&period=2026-11")
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertDownload("{$name}.pdf");
})->with([
    'cash flow' => ['cash_flow', 'Cash-flow-statement_November-2026_All-projects'],
    'cost summary' => ['cost_summary', 'Cost-summary_November-2026_All-projects'],
]);

test('a one-project PDF carries the project code in its name', function () {
    frSampleData($this);

    $this->actingAs($this->bookkeeper)
        ->get("/bookkeeper/financial-reports/export/pdf?report=cost_summary&period_type=quarter&period=2026-Q4&project={$this->wedding->project_id}")
        ->assertDownload("Cost-summary_Q4-2026_{$this->wedding->project_code}.pdf");
});

test('the Excel workbook has one sheet per section', function (string $report, array $sheets) {
    if (! class_exists(Writer::class)) {
        $this->markTestSkipped('openspout/openspout is not installed.');
    }
    frSampleData($this);

    $response = $this->actingAs($this->bookkeeper)
        ->get("/bookkeeper/financial-reports/export/xlsx?report={$report}&period_type=month&period=2026-11")
        ->assertOk();

    $path = $response->baseResponse->getFile()->getPathname();
    $zip = new ZipArchive;
    expect($zip->open($path))->toBeTrue();
    $workbook = $zip->getFromName('xl/workbook.xml');
    $zip->close();

    foreach ($sheets as $sheet) {
        expect($workbook)->toContain("name=\"{$sheet}\"");
    }
})->with([
    'cash flow' => ['cash_flow', ['Summary', 'Cash in', 'Cash out']],
    'cost summary' => ['cost_summary', ['Summary', 'By project', 'Expenses']],
]);

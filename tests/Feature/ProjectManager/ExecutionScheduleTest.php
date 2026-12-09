<?php

use App\Enums\Role;
use App\Mail\NoticeMail;
use App\Mail\WorkOrderMail;
use App\Models\AppointmentOutcome;
use App\Models\AppointmentOutcomeFile;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\DesignProposal;
use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\EventType;
use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\WorkOrders;
use Database\Seeders\ServiceAssetSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Project Manager > Projects > Fabrication and Installation: plan both stages (each with
 * its Head, activity, dates and instructions file), which emails each Head the work order;
 * reschedule a stage with a reason; the Heads' project files page (signed, no sign-in).
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(ServiceAssetSeeder::class);
    Storage::fake();
    Mail::fake();
    $this->travelTo(Carbon::parse('2026-12-07 10:00', 'Asia/Manila'));

    $this->pm = User::factory()->create(['role' => Role::ProjectManager, 'name' => 'Paolo Reyes']);
    $manager = Employee::create([
        'user_id' => $this->pm->id,
        'position_id' => EmployeePosition::where('position_name', 'Project Manager')->value('position_id'),
        'first_name' => 'Paolo',
        'last_name' => 'Reyes',
        'contact_number' => '09181112222',
        'email' => 'pm@example.com',
    ]);

    $this->fabHead = exHead('Fabrication Head', 'Mark', 'mark@example.com');
    $this->instHead = exHead('Installation Head', 'Jun', 'jun@example.com');

    $customer = Customer::create([
        'user_id' => User::factory()->create(['role' => Role::Customer])->id,
        'first_name' => 'Andrea',
        'last_name' => 'Santos',
        'contact_number' => '09171234567',
    ]);

    // The event is on Mar 7, 2027.
    $request = ServiceRequest::create([
        'customer_id' => $customer->customer_id,
        'request_type' => ServiceRequest::TYPE_STANDARD,
        'event_type_id' => EventType::where('event_type_name', 'Wedding')->value('event_type_id'),
        'request_date' => '2026-10-01',
        'start_date' => '2027-03-07',
        'end_date' => '2027-03-07',
        'event_start_time' => '14:00:00',
        'event_end_time' => '22:00:00',
        'venue' => 'Grand Palace Events Hall, Quezon City',
        'guest_count' => 150,
        'budget_min' => 100000,
        'budget_max' => 250000,
        'project_description' => 'Rustic garden wedding.',
        'request_status' => ServiceRequest::STATUS_APPROVED,
        'reviewed_at' => now(),
    ]);

    // Fabricating: the contract is verified.
    $this->project = Project::create([
        'service_request_id' => $request->service_request_id,
        'project_manager_id' => $manager->employee_id,
        'current_status_id' => ProjectStatus::idFor(ProjectStatus::FABRICATING),
        'customer_proceed_decision' => Project::DECISION_PROCEED,
        'ocular_visit_required' => false,
    ]);
    $this->project->contracts()->create([
        'version_number' => 1,
        'status' => Contract::STATUS_VERIFIED,
        'issued_at' => now()->subDays(10),
        'verified_at' => now()->subDays(8),
        'contract_file_path' => 'contract.pdf',
        'contract_data' => [],
    ]);

    // The approved design, with its 2D file and items.
    $design = DesignProposal::create([
        'project_id' => $this->project->project_id,
        'version_number' => 2,
        'quotation_amount' => 200000,
        'status' => DesignProposal::STATUS_SUBMITTED,
        'submitted_at' => now()->subDays(20),
        'pm_review_decision' => DesignProposal::APPROVED,
        'owner_review_decision' => DesignProposal::APPROVED,
        'customer_decision' => DesignProposal::APPROVED,
        'decision_date' => now()->subDays(15),
    ]);
    $design->items()->create(['item_name' => 'Floral arch', 'quantity' => 2, 'unit_price' => 50000, 'subtotal' => 100000, 'sort_order' => 1]);
    $design->items()->create(['item_name' => 'Stage backdrop', 'quantity' => 1, 'unit_price' => 100000, 'subtotal' => 100000, 'sort_order' => 2]);
    Storage::put('designs/2d.pdf', 'design');
    $this->designFile = $design->files()->create(['file_category' => 'design_2d', 'file_name' => 'Santos-2D-v2.pdf', 'file_path' => 'designs/2d.pdf', 'is_current' => true]);
});

function exHead(string $position, string $first, ?string $email): Employee
{
    return Employee::create([
        'position_id' => EmployeePosition::where('position_name', $position)->value('position_id'),
        'first_name' => $first,
        'last_name' => 'Cruz',
        'contact_number' => '09170000000',
        'email' => $email,
    ]);
}

function exFile(string $name = 'brief.pdf'): UploadedFile
{
    return UploadedFile::fake()->create($name, 200, str_ends_with($name, '.docx') ? 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' : 'application/pdf');
}

function exFab($test, array $override = []): array
{
    return array_merge(['headId' => $test->fabHead->employee_id, 'targetDate' => '2027-01-20', 'instructions' => exFile('Fabrication-brief.docx')], $override);
}

function exInst($test, array $override = []): array
{
    return array_merge(['headId' => $test->instHead->employee_id, 'startDate' => '2027-03-05', 'targetDate' => '2027-03-06', 'instructions' => exFile('Installation-brief.pdf')], $override);
}

function exSave($test, string $phase, array $data)
{
    return $test->actingAs($test->pm)->put(route('project-manager.projects.execution-schedule', [$test->project, $phase]), $data);
}

/** Fabrication, then installation. */
function exPlanBoth($test): void
{
    exSave($test, 'fabrication', exFab($test))->assertSessionHasNoErrors();
    exSave($test, 'installation', exInst($test))->assertSessionHasNoErrors();
}

function exReschedule($test, string $phase, array $data)
{
    return $test->actingAs($test->pm)->put(route('project-manager.projects.execution-schedule.reschedule', [$test->project, $phase]), $data);
}

function pmExPage($test): array
{
    $result = null;
    $test->actingAs($test->pm)
        ->get(route('project-manager.projects.show', $test->project))
        ->assertInertia(function (Assert $page) use (&$result) {
            $all = $page->toArray();
            $result = $all['props'] ?? $all;
        });

    return $result;
}

function exCurrent($test, string $type): ?ProjectSchedule
{
    return $test->project->schedules()->where('schedule_type', $type)->where('schedule_status', '!=', ProjectSchedule::STATUS_CANCELLED)->first();
}

/* ---------- Fabrication ---------- */

test('the page lists the heads once fabrication starts, and has no schedule yet', function () {
    $page = pmExPage($this);

    expect($page['project']['execution'])->toBeNull()
        ->and(collect($page['setUpHeads'])->pluck('name', 'phase')->all())->toEqual([
            'fabrication' => 'Mark Cruz',
            'installation' => 'Jun Cruz',
        ])
        ->and($page['setUpHeads'][0])->not->toHaveKey('activeAssignments');

    // Before the contract is verified, the Heads aren't loaded at all.
    $this->project->update(['current_status_id' => ProjectStatus::idFor(ProjectStatus::CONTRACT)]);
    expect(pmExPage($this)['setUpHeads'])->toBe([]);
});

test('scheduling fabrication saves the due date, starts today, and emails the Head the work order', function () {
    exSave($this, 'fabrication', exFab($this))->assertSessionHasNoErrors();

    $fab = exCurrent($this, ProjectSchedule::TYPE_FABRICATION);
    expect($fab->start_datetime->toDateString())->toBe('2026-12-07')
        ->and($fab->end_datetime->toDateString())->toBe('2027-01-20')
        ->and($fab->assigned_employee_id)->toEqual($this->fabHead->employee_id)
        ->and($fab->activity)->toBe(\App\Http\Controllers\Customer\ProjectController::titleOf($this->project->serviceRequest))
        ->and($fab->instructions_file_name)->toBe('Fabrication-brief.docx')
        ->and($fab->work_order_sent_at)->not->toBeNull()
        ->and(exCurrent($this, ProjectSchedule::TYPE_INSTALLATION))->toBeNull();
    Storage::assertExists([$fab->instructions_file_path, $fab->work_order_pdf_path]);

    $code = WorkOrders::code($this->project, 'fabrication');
    Mail::assertSent(WorkOrderMail::class, 1);
    $sent = Mail::sent(WorkOrderMail::class, fn (WorkOrderMail $m) => $m->hasTo('mark@example.com'))->first();
    expect($sent)->not->toBeNull()
        ->and($sent->order['code'])->toBe($code)
        ->and($sent->order['datesLabel'])->toBe('Due by')
        ->and($sent->order['dates'])->toBe('Wed, Jan 20, 2027')
        ->and(collect($sent->order['items'])->map(fn ($i) => [$i['name'], $i['quantity']])->all())->toBe([['Floral arch', 2], ['Stage backdrop', 1]])
        ->and($sent->order['filesUrl'])->toContain('/work-orders/'.$fab->schedule_id)
        ->and($sent->files)->toBe([
            ['path' => $fab->work_order_pdf_path, 'name' => "{$code}.pdf"],
            ['path' => $fab->instructions_file_path, 'name' => 'Fabrication-brief.docx'],
        ]);

    // The Project Manager gets the work summary.
    Mail::assertSent(NoticeMail::class, fn (NoticeMail $m) => $m->hasTo('pm@example.com') && $m->details['Work order'] === $code);

    $page = pmExPage($this)['project']['execution'];
    $base = "/project-manager/projects/{$this->project->project_id}/work-orders/{$fab->schedule_id}";
    expect($page['installation'])->toBeNull()
        ->and($page['fabrication'])->toMatchArray([
            'startDate' => '2026-12-07',
            'targetDate' => '2027-01-20',
            'state' => 'in_progress',
            'headName' => 'Mark Cruz',
            'headEmail' => 'mark@example.com',
            'completion' => null,
            'changes' => [],
        ])
        ->and($page['fabrication'])->not->toHaveKey('activity')
        ->and($page['fabrication']['workOrder']['pdfUrl'])->toBe("{$base}/pdf")
        ->and($page['fabrication']['workOrder']['instructions'])->toBe(['name' => 'Fabrication-brief.docx', 'url' => "{$base}/instructions"]);

    $this->actingAs($this->pm)->get("{$base}/pdf")->assertOk();
    $this->actingAs($this->pm)->get("{$base}/instructions")->assertDownload('Fabrication-brief.docx');
});

test('fabrication needs a Head, a due date from today to the event, and an instructions file', function () {
    exSave($this, 'fabrication', ['headId' => null, 'targetDate' => ''])->assertSessionHasErrors(['headId', 'targetDate', 'instructions']);
    exSave($this, 'fabrication', exFab($this, ['instructions' => UploadedFile::fake()->create('brief.txt', 10, 'text/plain')]))->assertSessionHasErrors('instructions');
    exSave($this, 'fabrication', exFab($this, ['targetDate' => '2026-12-06']))->assertSessionHasErrors('targetDate');
    exSave($this, 'fabrication', exFab($this, ['targetDate' => '2027-03-08']))->assertSessionHasErrors('targetDate');
    exSave($this, 'fabrication', exFab($this, ['headId' => $this->instHead->employee_id]))->assertSessionHasErrors('headId');

    expect($this->project->schedules()->count())->toBe(0);
    Mail::assertNothingSent();
});

test('fabrication can be scheduled once the contract is verified, and only once', function () {
    $this->project->update(['current_status_id' => ProjectStatus::idFor(ProjectStatus::CONTRACT)]);
    exSave($this, 'fabrication', exFab($this))->assertSessionHasErrors('schedule');
    expect($this->project->schedules()->count())->toBe(0);

    $this->project->update(['current_status_id' => ProjectStatus::idFor(ProjectStatus::FABRICATING)]);
    exSave($this, 'fabrication', exFab($this))->assertSessionHasNoErrors();
    exSave($this, 'fabrication', exFab($this))->assertSessionHasErrors('schedule');
    expect($this->project->schedules()->count())->toBe(1);
});

/* ---------- Installation ---------- */

test('installation can be scheduled once fabrication has a due date, for one set-up day after it and by the event', function () {
    exSave($this, 'installation', exInst($this))->assertSessionHasErrors('schedule');

    exSave($this, 'fabrication', exFab($this));
    exSave($this, 'installation', exInst($this, ['startDate' => '2027-01-20']))->assertSessionHasErrors('startDate'); // the due day itself
    exSave($this, 'installation', exInst($this, ['startDate' => '2027-03-08']))->assertSessionHasErrors('startDate'); // after the event
    exSave($this, 'installation', exInst($this, ['startDate' => '2027-03-07', 'targetDate' => '2027-03-09']))->assertSessionHasNoErrors(); // one day: the last day sent is ignored

    $inst = exCurrent($this, ProjectSchedule::TYPE_INSTALLATION);
    expect($inst->start_datetime->toDateString())->toBe('2027-03-07')
        ->and($inst->end_datetime->toDateString())->toBe('2027-03-07')
        ->and($inst->work_order_sent_at)->not->toBeNull();
    Mail::assertSent(WorkOrderMail::class, fn (WorkOrderMail $m) => $m->hasTo('jun@example.com')
        && $m->order['datesLabel'] === 'Set-up day' && $m->order['dates'] === 'Sun, Mar 7, 2027'
        && $m->order['egress'] === 'Sun, Mar 7, 2027, after the event ends');
});

/** Turns the test project into a custom project that runs Mar 1 – Mar 7, 2027 (a mall display). */
function exCustom($test): void
{
    $test->project->serviceRequest->update([
        'request_type' => ServiceRequest::TYPE_CUSTOM, 'event_type_id' => null, 'project_title' => 'Summer mall display',
        'start_date' => '2027-03-01', 'end_date' => '2027-03-07', 'event_start_time' => null, 'event_end_time' => null, 'guest_count' => null,
    ]);
    $test->project->unsetRelation('serviceRequest');
}

test('a custom project is set up by the first day of its run; egress is its last day', function () {
    exCustom($this);

    exSave($this, 'fabrication', exFab($this, ['targetDate' => '2027-03-01']))->assertSessionHasErrors('targetDate'); // due before the run starts
    exSave($this, 'fabrication', exFab($this))->assertSessionHasNoErrors();
    exSave($this, 'installation', exInst($this, ['startDate' => '2027-02-28']))->assertSessionHasErrors('scope'); // a custom project chooses its scope
    exSave($this, 'installation', exInst($this, ['startDate' => '2027-03-02', 'scope' => 'setup_pullout']))->assertSessionHasErrors('startDate'); // after the run opened
    exSave($this, 'installation', exInst($this, ['startDate' => '2027-02-28', 'scope' => 'setup_pullout']))->assertSessionHasNoErrors();

    Mail::assertSent(WorkOrderMail::class, fn (WorkOrderMail $m) => $m->order['phase'] === 'Installation'
        && $m->order['dates'] === 'Sun, Feb 28, 2027'
        && $m->order['egress'] === 'Sun, Mar 7, 2027, the last day of the run');
});

test('a custom project that is only delivered: the stage is Delivery, with no egress', function () {
    exCustom($this);
    exSave($this, 'fabrication', exFab($this))->assertSessionHasNoErrors();
    exSave($this, 'installation', exInst($this, ['startDate' => '2027-02-26', 'scope' => 'delivery']))->assertSessionHasNoErrors();

    expect($this->project->refresh()->site_scope)->toBe('delivery');
    Mail::assertSent(WorkOrderMail::class, fn (WorkOrderMail $m) => $m->order['phase'] === 'Delivery'
        && $m->order['datesLabel'] === 'Delivery day'
        && $m->order['egress'] === null);

    $page = $this->actingAs($this->pm)->get(route('project-manager.projects.show', $this->project));
    $page->assertInertia(fn (Assert $p) => $p->where('project.siteScope', 'delivery'));

    // The calendar shows the delivery and no egress.
    $milestones = [];
    $this->actingAs($this->pm)->get(route('project-manager.calendar').'?month=2027-02')
        ->assertInertia(function (Assert $p) use (&$milestones) {
            $all = $p->toArray();
            $milestones = ($all['props'] ?? $all)['milestones'];
        });
    $types = collect($milestones)->pluck('type');
    expect($types)->toContain('delivery')->not->toContain('installation')->not->toContain('egress');
});

test('set up only keeps the installation but drops the egress; standard events ignore the scope', function () {
    exCustom($this);
    exSave($this, 'fabrication', exFab($this))->assertSessionHasNoErrors();
    exSave($this, 'installation', exInst($this, ['startDate' => '2027-02-26', 'scope' => 'setup_only']))->assertSessionHasNoErrors();

    Mail::assertSent(WorkOrderMail::class, fn (WorkOrderMail $m) => $m->order['phase'] === 'Installation'
        && $m->order['datesLabel'] === 'Set-up day'
        && $m->order['egress'] === null);
});

test('a standard event always sets up and pulls out', function () {
    $this->project->update(['site_scope' => 'delivery']);

    expect($this->project->refresh()->siteScope())->toBe('setup_pullout')
        ->and($this->project->hasEgress())->toBeTrue();
});

test('a Head without an email: the stage is saved, and the work order can be resent later', function () {
    $this->fabHead->update(['email' => '']);

    exSave($this, 'fabrication', exFab($this))->assertSessionHasNoErrors();

    $fab = exCurrent($this, ProjectSchedule::TYPE_FABRICATION);
    expect($fab->work_order_sent_at)->toBeNull()
        ->and(pmExPage($this)['project']['execution']['fabrication']['workOrder']['sentAt'])->toBeNull();
    Mail::assertNotSent(WorkOrderMail::class);

    $resend = fn () => $this->actingAs($this->pm)->post(route('project-manager.projects.work-orders.send', [$this->project, 'fabrication']));
    $resend()->assertSessionHasErrors(['workOrder' => 'Mark Cruz has no email address in the employee records.']);

    $this->fabHead->update(['email' => 'mark@example.com']);
    $resend()->assertSessionHasNoErrors();
    expect($fab->refresh()->work_order_sent_at)->not->toBeNull();
    Mail::assertSent(WorkOrderMail::class, fn (WorkOrderMail $m) => $m->hasTo('mark@example.com'));
});

/* ---------- Rescheduling ---------- */

test('rescheduling fabrication moves the due date, keeps the start and instructions, and resends the work order', function () {
    exPlanBoth($this);
    $before = exCurrent($this, ProjectSchedule::TYPE_FABRICATION);
    Mail::fake();

    $other = exHead('Fabrication Head', 'Ramon', 'ramon@example.com');
    $move = ['headId' => $other->employee_id, 'targetDate' => '2027-01-25'];

    exReschedule($this, 'fabrication', $move)->assertSessionHasErrors('reason');
    exReschedule($this, 'fabrication', array_merge($move, ['targetDate' => '2027-03-05', 'reason' => 'Late.']))->assertSessionHasErrors('targetDate'); // installation starts that day
    exReschedule($this, 'fabrication', $move + ['reason' => 'The supplier delivered late.'])->assertSessionHasNoErrors();

    $fab = exCurrent($this, ProjectSchedule::TYPE_FABRICATION);
    expect($fab->start_datetime->toDateString())->toBe('2026-12-07')
        ->and($fab->end_datetime->toDateString())->toBe('2027-01-25')
        ->and($fab->assigned_employee_id)->toEqual($other->employee_id)
        ->and($fab->instructions_file_path)->toBe($before->instructions_file_path)
        ->and($fab->work_order_sent_at)->not->toBeNull();

    Mail::assertSent(WorkOrderMail::class, fn (WorkOrderMail $m) => $m->hasTo('ramon@example.com'));
    Mail::assertSent(NoticeMail::class, fn (NoticeMail $m) => $m->heading === "Your project's Fabrication was rescheduled"
        && $m->details['Reason'] === 'The supplier delivered late.'
        && $m->details['New due date'] === 'Jan 25, 2027');

    $stage = pmExPage($this)['project']['execution']['fabrication'];
    expect($stage['headName'])->toBe('Ramon Cruz')
        ->and($stage['changes'])->toBe([['reason' => 'The supplier delivered late.', 'startDate' => '2026-12-07', 'targetDate' => '2027-01-20', 'by' => 'Paolo Reyes']]);
});

test('rescheduling installation can replace the instructions file, and stays by the event', function () {
    exPlanBoth($this);

    exReschedule($this, 'installation', [
        'headId' => $this->instHead->employee_id, 'startDate' => '2027-03-06', 'targetDate' => '2027-03-07',
        'reason' => 'The venue moved the ingress.', 'instructions' => exFile('New-brief.pdf'),
    ])->assertSessionHasNoErrors();

    expect(exCurrent($this, ProjectSchedule::TYPE_INSTALLATION)->instructions_file_name)->toBe('New-brief.pdf');

    exReschedule($this, 'installation', [
        'headId' => $this->instHead->employee_id, 'startDate' => '2027-03-08', 'targetDate' => '2027-03-08', 'reason' => 'Later.',
    ])->assertSessionHasErrors('startDate');
});

test('a finished stage cannot be rescheduled', function () {
    exPlanBoth($this);
    exCurrent($this, ProjectSchedule::TYPE_FABRICATION)->update(['schedule_status' => ProjectSchedule::STATUS_COMPLETED, 'completed_at' => now()]);

    exReschedule($this, 'fabrication', ['headId' => $this->fabHead->employee_id, 'targetDate' => '2027-01-23', 'reason' => 'Late.'])->assertSessionHasErrors('schedule');

    expect(pmExPage($this)['project']['execution']['fabrication']['completion'])->not->toBeNull();
});

/* ---------- The Head's other work ---------- */

test("a Head's other work shows on the date picker, not this project's", function () {
    exPlanBoth($this);
    $otherRequest = $this->project->serviceRequest->replicate(['request_code']);
    $otherRequest->save();
    $other = Project::create([
        'service_request_id' => $otherRequest->service_request_id,
        'project_manager_id' => $this->project->project_manager_id,
        'current_status_id' => ProjectStatus::idFor(ProjectStatus::FABRICATING),
        'customer_proceed_decision' => Project::DECISION_PROCEED,
    ]);
    $other->schedules()->create([
        'schedule_type' => ProjectSchedule::TYPE_FABRICATION,
        'start_datetime' => '2027-01-04 00:00:00',
        'end_datetime' => '2027-01-15 23:59:59',
        'schedule_status' => ProjectSchedule::STATUS_CONFIRMED,
        'assigned_employee_id' => $this->fabHead->employee_id,
    ]);

    // A full page load doesn't include it; the date picker asks for it with ?head=.
    $url = route('project-manager.projects.show', $this->project).'?head='.$this->fabHead->employee_id;
    $page = null;
    $this->actingAs($this->pm)->get($url)->assertInertia(function (Assert $p) use (&$page) {
        $page = $p->toArray();
    });
    expect($page['props'])->not->toHaveKey('headCalendar');

    $result = $this->actingAs($this->pm)->get($url, [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) ($page['version'] ?? ''),
        'X-Inertia-Partial-Component' => $page['component'],
        'X-Inertia-Partial-Data' => 'headCalendar',
    ])->assertOk()->json('props.headCalendar');

    // Fabrication shows on its due day only.
    $code = (string) $other->refresh()->project_code;
    expect($result['headId'])->toBe($this->fabHead->employee_id)
        ->and($result['work'])->toBe([['code' => $code, 'stage' => 'fabrication', 'start' => '2027-01-04', 'end' => '2027-01-15']])
        ->and($result['busy'])->toBe(['2027-01-15' => ["{$code} fabrication due"]]);
});

/* ---------- The Heads' project files page ---------- */

test("the work order link opens the Head's project files without signing in", function () {
    exSave($this, 'fabrication', exFab($this));
    $fab = exCurrent($this, ProjectSchedule::TYPE_FABRICATION);
    $orders = app(WorkOrders::class);
    auth()->logout();

    $this->get($orders->filesUrl($fab))
        ->assertOk()
        ->assertSee('Santos-2D-v2.pdf')
        ->assertSee('Floral arch')
        ->assertSee('Fabrication-brief.docx')
        ->assertSee('Due by Jan 20, 2027')
        ->assertDontSee('Site assessment');

    $this->get($orders->fileUrl($fab, 'design', $this->designFile->proposal_file_id, true))->assertDownload('Santos-2D-v2.pdf');
    $this->get($orders->fileUrl($fab, 'order'))->assertOk();

    // Unsigned or changed links don't work.
    $this->get('/work-orders/'.$fab->schedule_id)->assertForbidden();
    $this->get(str_replace('/design/'.$this->designFile->proposal_file_id, '/design/999', $orders->fileUrl($fab, 'design', $this->designFile->proposal_file_id)))->assertForbidden();

    // After the event week the link stops working.
    $url = $orders->filesUrl($fab);
    $this->travelTo(Carbon::parse('2027-03-15 10:00', 'Asia/Manila'));
    $this->get($url)->assertForbidden();
});

test('the installation page also has the site assessment, and a replaced work order says so', function () {
    $visit = $this->project->schedules()->create([
        'schedule_type' => ProjectSchedule::TYPE_OCULAR_VISIT,
        'start_datetime' => '2026-11-10 10:00:00',
        'end_datetime' => '2026-11-10 11:00:00',
        'schedule_status' => ProjectSchedule::STATUS_COMPLETED,
    ]);
    $outcome = AppointmentOutcome::create(['schedule_id' => $visit->schedule_id, 'notes' => 'Measured.', 'recorded_by' => $this->pm->id, 'recorded_at' => now()]);
    Storage::put('site/report.pdf', 'report');
    $report = $outcome->files()->create(['file_type' => AppointmentOutcomeFile::TYPE_REPORT, 'file_name' => 'Site-report.pdf', 'file_path' => 'site/report.pdf']);

    exPlanBoth($this);
    $inst = exCurrent($this, ProjectSchedule::TYPE_INSTALLATION);
    $orders = app(WorkOrders::class);

    $this->get($orders->filesUrl($inst))->assertOk()->assertSee('Site assessment report')->assertSee('Site-report.pdf');
    $this->get($orders->fileUrl($inst, 'site', $report->outcome_file_id))->assertOk();

    $old = $orders->filesUrl($inst);
    exReschedule($this, 'installation', [
        'headId' => $this->instHead->employee_id, 'startDate' => '2027-03-06', 'targetDate' => '2027-03-07', 'reason' => 'Venue change.',
    ])->assertSessionHasNoErrors();

    $this->get($old)->assertOk()->assertSee('replaced by a newer one')->assertDontSee('Site-report.pdf');
});

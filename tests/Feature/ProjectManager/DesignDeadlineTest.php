<?php

use App\Enums\Role;
use App\Mail\NoticeMail;
use App\Models\Customer;
use App\Models\DesignProposal;
use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\EventType;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\ConsultationScheduler;
use App\Services\DeadlineReminders;
use App\Services\DesignDeadlines;
use App\Services\Holidays;
use Database\Seeders\ServiceAssetSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

/*
 * The general holidays every calendar closes on, the automatic proposal deadline after the
 * Owner or the customer returns a version, and the Design Specialist's reminder.
 */

beforeEach(function () {
    $this->seed(ServiceAssetSeeder::class);
    Mail::fake();

    $this->designer = Employee::create([
        'user_id' => User::factory()->create(['role' => Role::DesignSpecialist])->id,
        'position_id' => EmployeePosition::where('position_name', 'Design Specialist')->value('position_id'),
        'first_name' => 'Bianca',
        'last_name' => 'Cruz',
        'contact_number' => '09181234567',
        'email' => 'bianca@example.com',
        'employee_status' => Employee::STATUS_ACTIVE,
    ]);
    $this->manager = Employee::create([
        'user_id' => User::factory()->create(['role' => Role::ProjectManager])->id,
        'position_id' => EmployeePosition::where('position_name', 'Project Manager')->value('position_id'),
        'first_name' => 'Paolo',
        'last_name' => 'Reyes',
        'contact_number' => '09189876543',
        'email' => 'paolo@example.com',
        'employee_status' => Employee::STATUS_ACTIVE,
    ]);
    $this->customer = Customer::create([
        'user_id' => User::factory()->create(['role' => Role::Customer])->id,
        'first_name' => 'Andrea',
        'last_name' => 'Santos',
        'contact_number' => '09171234567',
    ]);
});

afterEach(fn () => Carbon::setTestNow());

/** A project in Designing with Bianca, whose event starts on $eventDate. */
function ddProject($test, string $eventDate, ?string $deadline = null): Project
{
    $request = ServiceRequest::create([
        'customer_id' => $test->customer->customer_id,
        'request_type' => ServiceRequest::TYPE_STANDARD,
        'event_type_id' => EventType::where('event_type_name', 'Wedding')->value('event_type_id'),
        'request_date' => '2026-11-01',
        'start_date' => $eventDate,
        'end_date' => $eventDate,
        'event_start_time' => '14:00:00',
        'event_end_time' => '22:00:00',
        'venue' => 'Grand Palace Events Hall, Quezon City',
        'guest_count' => 150,
        'budget_min' => 100000,
        'budget_max' => 250000,
        'request_status' => ServiceRequest::STATUS_APPROVED,
        'reviewed_at' => now(),
    ]);

    return Project::create([
        'service_request_id' => $request->service_request_id,
        'project_manager_id' => $test->manager->employee_id,
        'design_specialist_id' => $test->designer->employee_id,
        'design_deadline' => $deadline,
        'current_status_id' => ProjectStatus::idFor(ProjectStatus::DESIGNING),
        'customer_proceed_decision' => Project::DECISION_PROCEED,
        'ocular_visit_required' => false,
    ]);
}

function ddToday(string $date): void
{
    Carbon::setTestNow(Carbon::parse("{$date} 10:00", 'Asia/Manila'));
}

/* ---------- holidays ---------- */

test('the general holidays follow their rules each year, plus the proclaimed ones', function () {
    expect(Holidays::forYear(2026))->toBe([
        '2026-01-01' => "New Year's Day",
        '2026-03-20' => "Eid'l Fitr", // proclaimed (config/scheduling.php)
        '2026-04-02' => 'Maundy Thursday',
        '2026-04-03' => 'Good Friday',
        '2026-04-09' => 'Araw ng Kagitingan',
        '2026-05-01' => 'Labor Day',
        '2026-05-27' => "Eid'l Adha", // proclaimed (config/scheduling.php)
        '2026-06-12' => 'Independence Day',
        '2026-08-31' => 'National Heroes Day',
        '2026-11-30' => 'Bonifacio Day',
        '2026-12-25' => 'Christmas Day',
        '2026-12-30' => 'Rizal Day',
    ]);

    // 2027: Easter is Mar 28; the last Monday of August is Aug 30.
    expect(Holidays::name('2027-03-25'))->toBe('Maundy Thursday')
        ->and(Holidays::name('2027-03-26'))->toBe('Good Friday')
        ->and(Holidays::name('2027-08-30'))->toBe('National Heroes Day')
        ->and(Holidays::isHoliday('2027-08-31'))->toBeFalse();
});

test('the consultation calendar is closed on holidays', function () {
    ddToday('2026-12-05');
    $project = ddProject($this, '2027-03-05');
    // Approved Dec 23: the consultation booking week runs Dec 24 to 30.
    $project->serviceRequest->update(['reviewed_at' => '2026-12-23 09:00']);
    $project->unsetRelation('serviceRequest');
    $scheduler = app(ConsultationScheduler::class);

    $slots = $scheduler->availableSlots($project);
    expect($slots)->not->toHaveKey('2026-12-25')
        ->and($slots)->not->toHaveKey('2026-12-30')
        ->and($slots)->toHaveKey('2026-12-29')
        ->and($scheduler->slotProblem($project, '2026-12-25', '09:00'))->toBe("We're closed on Christmas Day. Please pick another day.")
        ->and($scheduler->rules($project)['holidays']->{'2026-12-25'})->toBe('Christmas Day');
});

/* ---------- automatic deadlines ---------- */

test('a returned version is due in 3 working days, skipping Sundays and holidays', function () {
    // Wed Dec 23: Thu 24 (1), Christmas closed, Sat 26 (2), Sunday closed, Mon 28 (3).
    ddToday('2026-12-23');
    $project = ddProject($this, '2027-03-05');

    expect(DesignDeadlines::applyAutomatic($project)?->toDateString())->toBe('2026-12-28')
        ->and($project->refresh()->design_deadline->toDateString())->toBe('2026-12-28')
        ->and(DesignDeadlines::state($project))->toMatchArray(['tight' => false, 'missing' => false]);
});

test('on a tight schedule the deadline shrinks to 2 working days and is flagged', function () {
    // Sat Dec 5; event Thu Dec 17. 3 working days (Dec 9) leaves 8 days: tight → Dec 8.
    ddToday('2026-12-05');
    $project = ddProject($this, '2026-12-17');

    expect(DesignDeadlines::applyAutomatic($project)?->toDateString())->toBe('2026-12-08')
        ->and(DesignDeadlines::state($project->refresh()))->toMatchArray(['date' => '2026-12-08', 'tight' => true]);
});

test('with no time left before the event no deadline is set and the Project Manager is told', function () {
    ddToday('2026-12-05');
    $project = ddProject($this, '2026-12-08', deadline: '2026-12-07');

    expect(DesignDeadlines::applyAutomatic($project))->toBeNull()
        ->and($project->refresh()->design_deadline)->toBeNull()
        ->and(DesignDeadlines::state($project))->toMatchArray(['missing' => true]);
});

test('the customer asking for changes sets the next deadline automatically', function () {
    ddToday('2026-12-05');
    $project = ddProject($this, '2027-03-05');
    $proposal = DesignProposal::create([
        'project_id' => $project->project_id,
        'design_specialist_id' => $this->designer->employee_id,
        'version_number' => 1,
        'quotation_amount' => 150000,
        'status' => DesignProposal::STATUS_SUBMITTED,
        'submitted_at' => now()->subDay(),
        'pm_review_decision' => DesignProposal::APPROVED,
        'owner_review_decision' => DesignProposal::APPROVED,
    ]);

    $this->actingAs(User::find($this->customer->user_id))
        ->post(route('customer.projects.design.revision', [$project, $proposal]), ['comments' => 'Please use sage green for the backdrop.'])
        ->assertSessionHasNoErrors();

    expect($project->refresh()->design_deadline->toDateString())->toBe('2026-12-09');
});

/* ---------- reminders ---------- */

test('the Design Specialist is reminded 2 days before the proposal is due', function () {
    ddToday('2026-12-07');
    ddProject($this, '2027-03-05', deadline: '2026-12-09');
    ddProject($this, '2027-03-05', deadline: '2026-12-10'); // not yet

    expect(app(DeadlineReminders::class)->send())->toBe(1);
    Mail::assertSent(NoticeMail::class, fn (NoticeMail $m) => $m->hasTo('bianca@example.com') && $m->heading === 'Your design proposal is due soon');
});

test('no reminder once the version is submitted', function () {
    ddToday('2026-12-07');
    $project = ddProject($this, '2027-03-05', deadline: '2026-12-09');
    DesignProposal::create([
        'project_id' => $project->project_id,
        'design_specialist_id' => $this->designer->employee_id,
        'version_number' => 1,
        'quotation_amount' => 150000,
        'status' => DesignProposal::STATUS_SUBMITTED,
    ]);

    expect(app(DeadlineReminders::class)->send())->toBe(0);
    Mail::assertNothingSent();
});

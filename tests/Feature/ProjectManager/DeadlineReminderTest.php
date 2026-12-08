<?php

use App\Enums\Role;
use App\Mail\NoticeMail;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\EventType;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\ServiceRequest;
use App\Models\User;
use Database\Seeders\ServiceAssetSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

/*
 * The Fabrication / Installation Head gets an automated
 * deadline reminder email 2 days before the target completion date.
 * Fabrication target: Jan 20, 2027 → reminder on Jan 18. Installation target: Feb 13, 2027 → Feb 11.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(ServiceAssetSeeder::class);
    Mail::fake();
    \Illuminate\Support\Facades\Storage::fake();
    Carbon::setTestNow(Carbon::parse('2026-12-07 10:00', 'Asia/Manila'));

    $this->pm = User::factory()->create(['role' => Role::ProjectManager, 'name' => 'Paolo Reyes']);
    $manager = Employee::create([
        'user_id' => $this->pm->id,
        'position_id' => EmployeePosition::where('position_name', 'Project Manager')->value('position_id'),
        'first_name' => 'Paolo',
        'last_name' => 'Reyes',
        'contact_number' => '09181112222',
        'email' => 'pm@example.com',
    ]);

    $this->fabHead = drHead('Fabrication Head', 'Mark', 'mark@example.com');
    $this->instHead = drHead('Installation Head', 'Jun', 'jun@example.com');

    $customer = Customer::create([
        'user_id' => User::factory()->create(['role' => Role::Customer])->id,
        'first_name' => 'Andrea',
        'last_name' => 'Santos',
        'contact_number' => '09171234567',
    ]);

    $request = ServiceRequest::create([
        'customer_id' => $customer->customer_id,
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
        'project_description' => 'Rustic garden wedding.',
        'request_status' => ServiceRequest::STATUS_APPROVED,
        'reviewed_at' => now(),
    ]);

    // Fabricating: the contract is verified, so work has started.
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

    // Both stages planned with their Heads.
    $brief = fn (string $name) => \Illuminate\Http\UploadedFile::fake()->create($name, 100, 'application/pdf');
    $this->actingAs($this->pm)->put(route('project-manager.projects.execution-schedule', [$this->project, 'fabrication']), [
        'headId' => $this->fabHead->employee_id, 'targetDate' => '2027-01-20', 'instructions' => $brief('fab.pdf'),
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->pm)->put(route('project-manager.projects.execution-schedule', [$this->project, 'installation']), [
        'headId' => $this->instHead->employee_id, 'startDate' => '2027-02-12', 'targetDate' => '2027-02-13', 'instructions' => $brief('inst.pdf'),
    ])->assertSessionHasNoErrors();

    Mail::fake(); // only count the reminders
});

afterEach(fn () => Carbon::setTestNow());

function drHead(string $position, string $first, ?string $email): Employee
{
    return Employee::create([
        'position_id' => EmployeePosition::where('position_name', $position)->value('position_id'),
        'first_name' => $first,
        'last_name' => 'Cruz',
        'contact_number' => '09170000000',
        'email' => $email,
    ]);
}

function drRunOn(string $date)
{
    Carbon::setTestNow(Carbon::parse($date.' 08:00', 'Asia/Manila'));

    return test()->artisan('schedules:remind-deadlines')->assertSuccessful();
}

test('the head is reminded 2 days before the target date', function () {
    drRunOn('2027-01-18');

    Mail::assertSent(NoticeMail::class, 1);
    Mail::assertSent(NoticeMail::class, fn (NoticeMail $m) => $m->hasTo('mark@example.com')
        && $m->heading === 'Fabrication is due in 2 days'
        && $m->details['Target date'] === 'Jan 20, 2027');
});

test('no reminder on the other days', function () {
    drRunOn('2027-01-17');
    drRunOn('2027-01-19');

    Mail::assertNothingSent();
});

test('the installation head is reminded for installation', function () {
    drRunOn('2027-02-11');

    Mail::assertSent(NoticeMail::class, fn (NoticeMail $m) => $m->hasTo('jun@example.com') && $m->heading === 'Installation is due in 2 days');
});

test('a cancelled project gets no reminder', function () {
    $this->project->update(['current_status_id' => ProjectStatus::idFor(ProjectStatus::CANCELLED)]);

    drRunOn('2027-01-18');

    Mail::assertNothingSent();
});
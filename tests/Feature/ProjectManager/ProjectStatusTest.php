<?php

use App\Enums\Role;
use App\Models\Contract;
use App\Models\Billing;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\EventType;
use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\ExecutionSchedules;
use Database\Seeders\ServiceAssetSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use App\Mail\NoticeMail;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * The project's status: marking a stage done (1–10 photos) moves the project on, and
 * installation done completes it, even with the final bill unpaid. Cancelling needs
 * remarks and emails both Heads and the customer.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(ServiceAssetSeeder::class);
    Mail::fake();
    Storage::fake();
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-07 10:00', 'Asia/Manila'));

    $this->pm = User::factory()->create(['role' => Role::ProjectManager, 'name' => 'Paolo Reyes']);
    $manager = Employee::create([
        'user_id' => $this->pm->id,
        'position_id' => EmployeePosition::where('position_name', 'Project Manager')->value('position_id'),
        'first_name' => 'Paolo',
        'last_name' => 'Reyes',
        'contact_number' => '09181112222',
        'email' => 'pm@example.com',
    ]);

    $this->fabHead = psHead('Fabrication Head', 'Mark', 'mark@example.com');
    $this->instHead = psHead('Installation Head', 'Jun', 'jun@example.com');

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

    // Fabricating: the contract is verified and the down payment is paid.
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

    // Both stages scheduled with their Heads; saving emails the work orders.
    $brief = fn (string $name) => UploadedFile::fake()->create($name, 100, 'application/pdf');
    $this->actingAs($this->pm)->put(route('project-manager.projects.execution-schedule', [$this->project, 'fabrication']), [
        'headId' => $this->fabHead->employee_id, 'targetDate' => '2027-01-20', 'instructions' => $brief('fab.pdf'),
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->pm)->put(route('project-manager.projects.execution-schedule', [$this->project, 'installation']), [
        'headId' => $this->instHead->employee_id, 'startDate' => '2027-02-12', 'targetDate' => '2027-02-13', 'instructions' => $brief('inst.pdf'),
    ])->assertSessionHasNoErrors();
    Mail::fake(); // only count the emails sent from here on
});

function psHead(string $position, string $first, ?string $email): Employee
{
    return Employee::create([
        'position_id' => EmployeePosition::where('position_name', $position)->value('position_id'),
        'first_name' => $first,
        'last_name' => 'Cruz',
        'contact_number' => '09170000000',
        'email' => $email,
    ]);
}

function psDone($test, string $phase, int $photos = 2)
{
    $files = array_map(fn ($i) => UploadedFile::fake()->image("done-{$i}.jpg"), $photos > 0 ? range(1, $photos) : []);

    return $test->actingAs($test->pm)->post(route('project-manager.projects.assignments.complete', [$test->project, $phase]), ['photos' => $files, 'note' => 'All set up.']);
}

function psCancel($test, ?string $remarks)
{
    return $test->actingAs($test->pm)->patch(route('project-manager.projects.status', $test->project), ['status' => 'Cancelled', 'remarks' => $remarks]);
}

function psStatus($test): string
{
    return $test->project->fresh()->status->status_name;
}

test('marking fabrication done needs photos, then opens installation and notifies the customer', function () {
    psDone($this, 'fabrication', 0)->assertSessionHasErrors('photos');
    expect(psStatus($this))->toBe(ProjectStatus::FABRICATING);

    psDone($this, 'fabrication')->assertSessionHasNoErrors();

    expect(psStatus($this))->toBe(ProjectStatus::INSTALLING);
    Mail::assertSent(NoticeMail::class, fn (NoticeMail $m) => $m->heading === 'Fabrication is done'
        && $m->details['Note from your Project Manager'] === 'All set up.'
        && $m->buttonText === 'View the photos');
});

test('marking installation done completes the project with the note as remarks, even with the final bill unpaid', function () {
    psDone($this, 'fabrication');
    $this->project->billings()->create([
        'amount' => 175000,
        'billing_type' => Billing::TYPE_FINAL_BILLING,
        'issued_at' => now()->subDays(8),
        'due_date' => '2027-03-07',
        'status' => Billing::STATUS_ISSUED,
        'description' => 'Final bill (contract price minus the reservation fee)',
    ]);
    psDone($this, 'installation')->assertSessionHasNoErrors();

    $project = $this->project->fresh();
    expect($project->status->status_name)->toBe(ProjectStatus::COMPLETED)
        ->and($project->status_remarks)->toBe('All set up.')
        ->and($project->status_changed_at)->not->toBeNull();

    // The project page marks the final bill as unpaid (the header and the Completed step read it).
    $this->actingAs($this->pm)->get(route('project-manager.projects.show', $this->project))
        ->assertInertia(fn (Assert $page) => $page
            ->where('project.statusUpdates.0.status', 'Completed')
            ->where('project.billCards.0.kind', 'final_bill')
            ->where('project.billCards.0.state', 'unpaid'));

    // So does the Owner's.
    $this->actingAs(User::factory()->create(['role' => Role::Owner]))->get("/owner/projects/{$this->project->project_id}")
        ->assertInertia(fn (Assert $page) => $page->where('project.finalBillState', 'unpaid'));

    // The customer is told the bill is still due, with a button to pay it.
    $bill = $project->billings()->where('billing_type', Billing::TYPE_FINAL_BILLING)->sole();
    Mail::assertSent(NoticeMail::class, fn (NoticeMail $m) => $m->heading === 'Your project is completed'
        && in_array('Your final bill of ₱175,000.00 is due by Mar 7, 2027.', $m->lines, true)
        && $m->details['Note from your Project Manager'] === 'All set up.'
        && $m->buttonText === 'Pay your final bill'
        && str_ends_with((string) $m->buttonUrl, "/customer/billing/{$bill->billing_id}"));
});

test('with the final bill paid, the completion email links to the project page instead', function () {
    psDone($this, 'fabrication');
    $this->project->billings()->create([
        'amount' => 175000,
        'billing_type' => Billing::TYPE_FINAL_BILLING,
        'issued_at' => now()->subDays(8),
        'due_date' => '2027-03-07',
        'status' => Billing::STATUS_PAID,
        'description' => 'Final bill (contract price minus the reservation fee)',
    ]);
    psDone($this, 'installation')->assertSessionHasNoErrors();

    Mail::assertSent(NoticeMail::class, fn (NoticeMail $m) => $m->heading === 'Your project is completed'
        && $m->buttonText === 'View the photos'
        && str_ends_with((string) $m->buttonUrl, "/customer/projects/{$this->project->project_id}")
        && ! collect($m->lines)->contains(fn ($l) => str_contains($l, 'final bill')));
});

test('a phase cannot be marked done before its work order is sent', function () {
    $this->project->schedules()->update(['work_order_sent_at' => null]);

    psDone($this, 'fabrication')->assertSessionHasErrors('photos');

    expect(psStatus($this))->toBe(ProjectStatus::FABRICATING);
});

test('cancelling needs remarks, saves them and emails both heads and the customer', function () {
    psCancel($this, '  ')->assertSessionHasErrors('remarks');
    expect(psStatus($this))->toBe(ProjectStatus::FABRICATING);

    psCancel($this, 'The customer cancelled the event.')->assertSessionHasNoErrors();

    $project = $this->project->fresh();
    expect($project->status->status_name)->toBe(ProjectStatus::CANCELLED)
        ->and($project->status_remarks)->toBe('The customer cancelled the event.');

    Mail::assertSent(NoticeMail::class, fn (NoticeMail $m) => $m->hasTo('mark@example.com') && $m->heading === 'Project cancelled');
    Mail::assertSent(NoticeMail::class, fn (NoticeMail $m) => $m->hasTo('jun@example.com') && $m->heading === 'Project cancelled');
    Mail::assertSent(NoticeMail::class, fn (NoticeMail $m) => $m->heading === 'Your project was cancelled');
});

test('Completed cannot be set by hand, and a completed project cannot be cancelled', function () {
    $this->actingAs($this->pm)->patch(route('project-manager.projects.status', $this->project), ['status' => 'Completed', 'remarks' => 'Done'])
        ->assertSessionHasErrors('status');

    $this->project->update(['current_status_id' => ProjectStatus::idFor(ProjectStatus::COMPLETED)]);
    psCancel($this, 'Too late.')->assertSessionHasErrors('remarks');

    expect(psStatus($this))->toBe(ProjectStatus::COMPLETED);
});
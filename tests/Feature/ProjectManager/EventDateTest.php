<?php

use App\Enums\Role;
use App\Mail\NoticeMail;
use App\Models\Billing;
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
use App\Services\Contracts;
use Database\Seeders\ServiceAssetSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Project Manager > Projects > Move event date: a later date agreed with the customer,
 * recorded with its reason. Days with config('scheduling.events_per_day') other events
 * can't be picked; the final bill's due date follows; a signed contract stays; an
 * installation set for the old date is flagged; the customer is emailed.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(ServiceAssetSeeder::class);
    Storage::fake();
    Mail::fake();
    config(['scheduling.events_per_day' => 3]);
    $this->travelTo(Carbon::parse('2026-12-07 10:00', 'Asia/Manila'));

    $this->pm = User::factory()->create(['role' => Role::ProjectManager, 'name' => 'Paolo Reyes']);
    $this->manager = Employee::create([
        'user_id' => $this->pm->id,
        'position_id' => EmployeePosition::where('position_name', 'Project Manager')->value('position_id'),
        'first_name' => 'Paolo',
        'last_name' => 'Reyes',
        'contact_number' => '09181112222',
        'email' => 'pm@example.com',
    ]);

    // The event is on Mar 7, 2027, 2:00–10:00 PM.
    $this->project = edProject($this->manager, '2027-03-07', ProjectStatus::FABRICATING);
    $this->project->contracts()->create([
        'version_number' => 1,
        'status' => Contract::STATUS_VERIFIED,
        'issued_at' => now()->subDays(10),
        'verified_at' => now()->subDays(8),
        'contract_file_path' => 'contract.pdf',
        'contract_data' => [],
    ]);
    $this->finalBill = $this->project->billings()->create([
        'billing_type' => Billing::TYPE_FINAL_BILLING,
        'amount' => 150000,
        'issued_at' => now()->subDays(10),
        'due_date' => '2027-03-07',
        'status' => Billing::STATUS_ISSUED,
    ]);
});

/** A project with its request and event schedule, for one day. */
function edProject(Employee $manager, string $date, string $status, string $type = ServiceRequest::TYPE_STANDARD, ?string $end = null): Project
{
    // Contact numbers are unique, so each customer gets its own.
    static $count = 0;
    $count++;
    $customer = Customer::create([
        'user_id' => User::factory()->create(['role' => Role::Customer])->id,
        'first_name' => 'Andrea',
        'last_name' => 'Santos',
        'contact_number' => '0917'.str_pad((string) $count, 7, '0', STR_PAD_LEFT),
    ]);
    $request = ServiceRequest::create([
        'customer_id' => $customer->customer_id,
        'request_type' => $type,
        'event_type_id' => EventType::where('event_type_name', 'Wedding')->value('event_type_id'),
        'request_date' => '2026-10-01',
        'start_date' => $date,
        'end_date' => $end ?? $date,
        'event_start_time' => $type === ServiceRequest::TYPE_STANDARD ? '14:00:00' : null,
        'event_end_time' => $type === ServiceRequest::TYPE_STANDARD ? '22:00:00' : null,
        'venue' => 'Grand Palace Events Hall, Quezon City',
        'guest_count' => 150,
        'budget_min' => 100000,
        'budget_max' => 250000,
        'project_description' => 'Rustic garden wedding.',
        'request_status' => ServiceRequest::STATUS_APPROVED,
        'reviewed_at' => now(),
    ]);
    $project = Project::create([
        'service_request_id' => $request->service_request_id,
        'project_manager_id' => $manager->employee_id,
        'current_status_id' => ProjectStatus::idFor($status),
        'customer_proceed_decision' => Project::DECISION_PROCEED,
        'ocular_visit_required' => false,
    ]);
    $project->schedules()->create([
        'schedule_type' => ProjectSchedule::TYPE_EVENT,
        'start_datetime' => $type === ServiceRequest::TYPE_STANDARD ? "{$date} 14:00:00" : "{$date} 00:00:00",
        'end_datetime' => $type === ServiceRequest::TYPE_STANDARD ? ($end ?? $date).' 22:00:00' : ($end ?? $date).' 23:59:59',
        'schedule_status' => ProjectSchedule::STATUS_CONFIRMED,
    ]);

    return $project;
}

function edMove($test, Project $project, array $data = [])
{
    return $test->actingAs($test->pm)
        ->from("/project-manager/projects/{$project->project_id}")
        ->patch("/project-manager/projects/{$project->project_id}/event-date", array_merge([
            'startDate' => '2027-03-21',
            'startTime' => '15:00',
            'endTime' => '23:00',
            'reason' => 'Typhoon signal no. 3 over the venue on the event day.',
        ], $data));
}

it('moves the event, records the reason and moves the final bill due date', function () {
    edMove($this, $this->project)->assertSessionHasNoErrors()->assertRedirect();

    $request = $this->project->serviceRequest->fresh();
    expect($request->start_date->toDateString())->toBe('2027-03-21')
        ->and($request->end_date->toDateString())->toBe('2027-03-21')
        ->and(substr($request->event_start_time, 0, 5))->toBe('15:00');

    $event = $this->project->eventSchedule()->first();
    expect($event->start_datetime->format('Y-m-d H:i'))->toBe('2027-03-21 15:00')
        ->and($event->end_datetime->format('Y-m-d H:i'))->toBe('2027-03-21 23:00');

    $change = $this->project->eventDateChanges()->first();
    expect($change->old_start_date->toDateString())->toBe('2027-03-07')
        ->and($change->new_start_date->toDateString())->toBe('2027-03-21')
        ->and($change->reason)->toBe('Typhoon signal no. 3 over the venue on the event day.')
        ->and($change->changed_by)->toBe($this->pm->id);

    expect($this->finalBill->fresh()->due_date->toDateString())->toBe('2027-03-21');

    // The signed contract stays as it is.
    expect($this->project->contracts()->count())->toBe(1)
        ->and($this->project->contracts()->first()->status)->toBe(Contract::STATUS_VERIFIED);

    Mail::assertSent(NoticeMail::class, fn (NoticeMail $m) => str_contains($m->subjectLine, 'event date was moved')
        && $m->details['New date'] === 'Mar 21, 2027'
        && $m->details['Previous date'] === 'Mar 7, 2027'
        && $m->details['Reason'] === 'Typhoon signal no. 3 over the venue on the event day.');
});

it('puts an overdue final bill back to unpaid when the new date is ahead', function () {
    $this->finalBill->update(['status' => Billing::STATUS_OVERDUE]);

    edMove($this, $this->project)->assertSessionHasNoErrors();

    expect($this->finalBill->fresh()->status)->toBe(Billing::STATUS_ISSUED);
});

it('flags an installation set for the old date until it is rescheduled', function () {
    $installation = $this->project->schedules()->create([
        'schedule_type' => ProjectSchedule::TYPE_INSTALLATION,
        'start_datetime' => '2027-03-06 08:00:00',
        'end_datetime' => '2027-03-07 18:00:00',
        'schedule_status' => ProjectSchedule::STATUS_CONFIRMED,
    ]);

    edMove($this, $this->project)->assertSessionHasNoErrors();

    expect($installation->fresh()->needs_reschedule)->toBeTrue();

    $this->actingAs($this->pm)->get("/project-manager/projects/{$this->project->project_id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('project.execution.installation.needsReschedule', true)
            ->where('project.eventMove.from', 'Mar 7, 2027')
            ->where('project.eventMove.to', 'Mar 21, 2027'));
});

it('only moves to a later date', function () {
    edMove($this, $this->project, ['startDate' => '2027-03-07'])->assertSessionHasErrors('date');
    edMove($this, $this->project, ['startDate' => '2027-02-20'])->assertSessionHasErrors('date');

    expect($this->project->eventDateChanges()->count())->toBe(0);
});

it('needs a reason', function () {
    edMove($this, $this->project, ['reason' => ''])->assertSessionHasErrors('reason');
});

it('refuses a day that already has the most events for one day', function () {
    foreach (range(1, 3) as $i) {
        edProject($this->manager, '2027-03-21', ProjectStatus::CONTRACT);
    }

    edMove($this, $this->project)->assertSessionHasErrors(['date' => 'Mar 21, 2027 is fully booked. Pick another date.']);

    // A cancelled project's event doesn't count.
    Project::query()->where('project_id', '!=', $this->project->project_id)->first()
        ->update(['current_status_id' => ProjectStatus::idFor(ProjectStatus::CANCELLED)]);

    edMove($this, $this->project)->assertSessionHasNoErrors();
});

it('lists the other events per day for the date picker', function () {
    edProject($this->manager, '2027-03-21', ProjectStatus::DESIGNING);
    edProject($this->manager, '2027-03-21', ProjectStatus::BOOKED);
    edProject($this->manager, '2027-03-28', ProjectStatus::CONTRACT, ServiceRequest::TYPE_CUSTOM, '2027-03-29');

    // A full page load doesn't include it; the pop-up asks for it.
    $url = "/project-manager/projects/{$this->project->project_id}";
    $page = null;
    $this->actingAs($this->pm)->get($url)->assertInertia(function (Assert $p) use (&$page) {
        $page = $p->toArray();
    });
    expect($page['props'])->not->toHaveKey('eventCalendar');

    $this->actingAs($this->pm)
        ->get($url, [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) ($page['version'] ?? ''),
            'X-Inertia-Partial-Component' => $page['component'],
            'X-Inertia-Partial-Data' => 'eventCalendar',
        ])
        ->assertOk()
        ->assertJsonPath('props.eventCalendar.perDay', 3)
        ->assertJsonPath('props.eventCalendar.earliest', '2027-03-08')
        // Standard events fill a day; a custom project's days are a target, listed apart.
        ->assertJsonPath('props.eventCalendar.days', ['2027-03-21' => 2])
        ->assertJsonPath('props.eventCalendar.customDays', ['2027-03-28' => 1, '2027-03-29' => 1])
        ->assertJsonPath('props.eventCalendar.blocks', true);
});

it('does not count custom projects toward a full day, and never blocks moving a custom project', function () {
    // Two standard events and two custom runs on Mar 21: not full for a standard event.
    edProject($this->manager, '2027-03-21', ProjectStatus::CONTRACT);
    edProject($this->manager, '2027-03-21', ProjectStatus::CONTRACT);
    edProject($this->manager, '2027-03-20', ProjectStatus::CONTRACT, ServiceRequest::TYPE_CUSTOM, '2027-03-22');
    edProject($this->manager, '2027-03-21', ProjectStatus::CONTRACT, ServiceRequest::TYPE_CUSTOM, '2027-03-21');

    edMove($this, $this->project)->assertSessionHasNoErrors();

    // A third standard event fills the day, but a custom project can still move onto it.
    edProject($this->manager, '2027-03-21', ProjectStatus::CONTRACT);
    $custom = edProject($this->manager, '2027-03-10', ProjectStatus::DESIGNING, ServiceRequest::TYPE_CUSTOM, '2027-03-12');

    edMove($this, $custom, ['startDate' => '2027-03-21', 'endDate' => '2027-03-23', 'startTime' => null, 'endTime' => null])->assertSessionHasNoErrors();
});

it('keeps a custom project its own date range', function () {
    $custom = edProject($this->manager, '2027-04-10', ProjectStatus::DESIGNING, ServiceRequest::TYPE_CUSTOM, '2027-04-12');

    edMove($this, $custom, ['startDate' => '2027-05-01', 'endDate' => '2027-05-04', 'startTime' => null, 'endTime' => null])->assertSessionHasNoErrors();

    $event = $custom->eventSchedule()->first();
    expect($event->start_datetime->format('Y-m-d H:i'))->toBe('2027-05-01 00:00')
        ->and($event->end_datetime->format('Y-m-d'))->toBe('2027-05-04');
});

it('reissues an unsigned contract with the new date', function () {
    $project = edProject($this->manager, '2027-04-10', ProjectStatus::CONTRACT);
    $design = DesignProposal::create([
        'project_id' => $project->project_id,
        'version_number' => 1,
        'quotation_amount' => 200000,
        'status' => DesignProposal::STATUS_SUBMITTED,
        'submitted_at' => now()->subDays(20),
        'pm_review_decision' => DesignProposal::APPROVED,
        'owner_review_decision' => DesignProposal::APPROVED,
        'customer_decision' => DesignProposal::APPROVED,
        'decision_date' => now()->subDays(15),
    ]);
    $design->items()->create(['item_name' => 'Floral arch', 'quantity' => 2, 'unit_price' => 100000, 'subtotal' => 200000, 'sort_order' => 1]);
    app(Contracts::class)->issue($project, $design);

    edMove($this, $project, ['startDate' => '2027-04-24'])->assertSessionHasNoErrors();

    $versions = $project->contracts()->get();
    expect($versions)->toHaveCount(2)
        ->and($versions[0]->status)->toBe(Contract::STATUS_REPLACED)
        ->and($versions[0]->replaced_reason)->toStartWith('Event moved to Apr 24, 2027')
        ->and($versions[1]->status)->toBe(Contract::STATUS_ISSUED);
});

it('moves an event on the event day itself, but not after it or once completed', function () {
    $today = edProject($this->manager, '2026-12-07', ProjectStatus::INSTALLING);
    $this->actingAs($this->pm)->get("/project-manager/projects/{$today->project_id}")
        ->assertInertia(fn (Assert $page) => $page->where('project.canChangeEvent', true));
    edMove($this, $today, ['startDate' => '2026-12-20'])->assertSessionHasNoErrors();

    $past = edProject($this->manager, '2026-12-06', ProjectStatus::INSTALLING);
    edMove($this, $past, ['startDate' => '2026-12-20'])->assertSessionHasErrors(['date' => 'The event has passed.']);
    $this->actingAs($this->pm)->get("/project-manager/projects/{$past->project_id}")
        ->assertInertia(fn (Assert $page) => $page->where('project.canChangeEvent', false));

    $this->project->update(['current_status_id' => ProjectStatus::idFor(ProjectStatus::COMPLETED)]);
    edMove($this, $this->project)->assertSessionHasErrors('date');
});

it('cancels a project only from after the consultation until the end of the event day', function () {
    $cancel = fn (Project $p) => $this->actingAs($this->pm)
        ->patch("/project-manager/projects/{$p->project_id}/status", ['status' => 'Cancelled', 'remarks' => 'The customer called off the event.']);

    $consultation = edProject($this->manager, '2027-05-01', ProjectStatus::CONSULTATION);
    $cancel($consultation)->assertSessionHasErrors(['remarks' => 'This is available after the consultation.']);

    $past = edProject($this->manager, '2026-12-06', ProjectStatus::INSTALLING);
    $cancel($past)->assertSessionHasErrors(['remarks' => 'The event has passed.']);

    $today = edProject($this->manager, '2026-12-07', ProjectStatus::INSTALLING);
    $cancel($today)->assertSessionHasNoErrors();
    expect($today->fresh()->status->status_name)->toBe(ProjectStatus::CANCELLED);
});

it('shows the move to the customer and the Owner', function () {
    edMove($this, $this->project)->assertSessionHasNoErrors();

    $customer = $this->project->serviceRequest->customer->user;
    $this->actingAs($customer)->get("/customer/projects/{$this->project->project_id}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('project.eventMove.from', 'Mar 7, 2027')
            ->where('project.eventMove.reason', 'Typhoon signal no. 3 over the venue on the event day.'));

    $owner = User::factory()->create(['role' => Role::Owner]);
    $this->actingAs($owner)->get("/owner/projects/{$this->project->project_id}")
        ->assertInertia(fn (Assert $page) => $page->where('project.eventMove.to', 'Mar 21, 2027'));
});

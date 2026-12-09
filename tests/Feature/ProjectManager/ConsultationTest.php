<?php

use App\Enums\Role;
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
use App\Support\DemoMode;
use Database\Seeders\ServiceAssetSeeder;
use App\Mail\MeetingLinkMail;
use App\Mail\NoticeMail;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * The Projects pages (real data) and recording a consultation's outcome:
 * the summary, the decision, the ocular visit and, when they changed, the agreed event
 * details (with the requested values kept), plus the on-hold decision and the notes file.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(ServiceAssetSeeder::class);

    $this->pm = User::factory()->create(['role' => Role::ProjectManager, 'name' => 'Paolo Reyes']);
    $this->manager = Employee::create([
        'user_id' => $this->pm->id,
        'position_id' => EmployeePosition::where('position_name', 'Project Manager')->value('position_id'),
        'first_name' => 'Paolo',
        'last_name' => 'Reyes',
        'contact_number' => '09181112222',
        'email' => 'pm@example.com',
    ]);

    $customerUser = User::factory()->create(['role' => Role::Customer]);
    $this->customer = Customer::create([
        'user_id' => $customerUser->id,
        'first_name' => 'Andrea',
        'last_name' => 'Santos',
        'contact_number' => '09171234567',
    ]);

    $this->project = pmConsultationProject($this->customer, $this->manager);
    // The customer booked the consultation for tomorrow, 10:00 to 11:00.
    $this->booking = $this->project->schedules()->create([
        'schedule_type' => ProjectSchedule::TYPE_CONSULTATION,
        'start_datetime' => now()->addDay()->toDateString().' 10:00:00',
        'end_datetime' => now()->addDay()->toDateString().' 11:00:00',
        'schedule_status' => ProjectSchedule::STATUS_CONFIRMED,
        'meeting_mode' => 'online',
    ]);
});

/** An approved Wedding request (₱100,000 – ₱250,000) and its project, still at the consultation. */
function pmConsultationProject(Customer $customer, Employee $manager): Project
{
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

    $project = Project::create([
        'service_request_id' => $request->service_request_id,
        'project_manager_id' => $manager->employee_id,
        'current_status_id' => ProjectStatus::idFor(ProjectStatus::CONSULTATION),
    ]);

    $project->schedules()->create([
        'schedule_type' => ProjectSchedule::TYPE_EVENT,
        'start_datetime' => $request->start_date->toDateString().' 14:00:00',
        'end_datetime' => $request->end_date->toDateString().' 22:00:00',
        'schedule_status' => ProjectSchedule::STATUS_TENTATIVE,
    ]);

    return $project;
}

/** A complete "Completed" consultation; override what a test needs. */
function csPayload(array $overrides = []): array
{
    return array_merge([
        'outcome' => 'Completed',
        'summary' => 'Client confirmed the rustic theme and asked for a rain plan.',
        'additionalNotes' => 'Add a tent as backup.',
        'eventDate' => now()->addMonths(3)->addDay()->toDateString(),
        'startTime' => '15:00',
        'endTime' => '23:00',
        'venue' => 'Grand Palace Events Hall, Quezon City',
        'guests' => 180,
        'budget' => '₱250,000 – ₱500,000',
        'ocularVisitRequired' => true,
        'detailsChanged' => true,
        'decision' => 'Proceed',
        'decisionReason' => null,
    ], $overrides);
}

/** Moves the booked consultation to two hours ago (ended an hour ago), so its outcome can be recorded. */
function csStart($test): void
{
    $test->booking->update([
        'start_datetime' => now('Asia/Manila')->subHours(2)->format('Y-m-d H:i:s'),
        'end_datetime' => now('Asia/Manila')->subHour()->format('Y-m-d H:i:s'),
    ]);
}

/** Saves an outcome; the consultation is moved into the past first unless $started is false. */
function csSave($test, array $payload, bool $started = true)
{
    if ($started && $test->booking->fresh()?->schedule_status === ProjectSchedule::STATUS_CONFIRMED) {
        csStart($test);
    }

    return $test->actingAs($test->pm)->patch(route('project-manager.projects.consultation', $test->project), $payload);
}

/** A custom project (mall display, ₱100,000 – ₱250,000) at the consultation, with a booking an hour ago. */
function csCustomProject($test): Project
{
    $test->project->serviceRequest->update([
        'request_type' => ServiceRequest::TYPE_CUSTOM,
        'event_type_id' => null,
        'project_title' => 'Christmas mall display',
        'end_date' => now()->addMonths(3)->addDays(10)->toDateString(),
        'event_start_time' => null,
        'event_end_time' => null,
        'guest_count' => null,
    ]);

    return $test->project->fresh();
}

/* ---------- the Projects pages ---------- */

test('the projects list and a project page come from the database', function () {
    $this->actingAs($this->pm)
        ->get(route('project-manager.projects'))
        ->assertOk()
        ->assertInertia(function (Assert $page) {
            $all = $page->toArray();
            $projects = ($all['props'] ?? $all)['projects'];

            // The list carries one light row per project; the full details are on the project page.
            expect($projects)->toHaveCount(1)
                ->and($projects[0]['code'])->toStartWith('PRJ-')
                ->and($projects[0]['title'])->toBe("Andrea's Wedding")
                ->and($projects[0]['customer'])->toBe('Andrea Santos')
                ->and($projects[0]['status'])->toBe('Consultation')
                ->and($projects[0]['next'])->toBe('Send the meeting link for the consultation')
                ->and($projects[0]['attention'])->toBeTrue()
                ->and($projects[0])->not->toHaveKey('consultation');
        });

    $this->actingAs($this->pm)
        ->get(route('project-manager.projects.show', $this->project))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('project-manager/project-show')
            ->where('project.id', $this->project->project_id)
            ->where('project.reservationFee.amount', 25000));
});

/* ---------- recording the outcome ---------- */

test('a completed consultation saves the notes, the details and the decision, and issues the reservation fee', function () {
    csSave($this, csPayload())->assertSessionHasNoErrors();

    $this->booking->refresh();
    expect($this->booking->schedule_status)->toBe(ProjectSchedule::STATUS_COMPLETED)
        ->and($this->booking->outcome->notes)->toBe("Client confirmed the rustic theme and asked for a rain plan.\n\nAdditional details: Add a tent as backup.")
        ->and($this->booking->outcome->recorded_by)->toBe($this->pm->id);

    $project = $this->project->fresh(['serviceRequest', 'billings']);
    expect($project->customer_proceed_decision)->toBe(Project::DECISION_PROCEED)
        ->and($project->ocular_visit_required)->toBeTrue()
        ->and($project->serviceRequest->guest_count)->toBe(180)
        ->and($project->serviceRequest->event_start_time)->toBe('15:00:00')
        ->and((float) $project->serviceRequest->budget_max)->toBe(500000.0);

    // 10% of ₱500,000, the new budget's maximum.
    $fee = $project->billings->firstWhere('billing_type', Billing::TYPE_RESERVATION_FEE);
    expect((float) $fee->amount)->toBe(50000.0);

    // The event date moved with the agreed details.
    expect($project->eventSchedule->start_datetime->format('H:i'))->toBe('15:00');

    // The page shows it back.
    $this->actingAs($this->pm)
        ->get(route('project-manager.projects.show', $this->project))
        ->assertInertia(fn (Assert $page) => $page
            ->where('project.consultation.decision', 'Proceed')
            ->where('project.consultation.summary', 'Client confirmed the rustic theme and asked for a rain plan.')
            ->where('project.consultation.additionalNotes', 'Add a tent as backup.')
            ->where('project.consultation.recordedBy', 'Paolo Reyes')
            ->where('project.consultationAt', null));
});

test('"On hold" issues no bill and can be updated later to proceed', function () {
    csSave($this, csPayload(['decision' => 'On hold']))->assertSessionHasNoErrors();

    expect($this->project->fresh()->customer_proceed_decision)->toBe(Project::DECISION_HOLD)
        ->and($this->project->billings()->count())->toBe(0);

    csSave($this, csPayload(['decision' => 'Proceed']))->assertSessionHasNoErrors();

    expect($this->project->fresh()->customer_proceed_decision)->toBe(Project::DECISION_PROCEED)
        ->and($this->project->billings()->count())->toBe(1);
});

test('"Do not proceed" needs a reason and cancels the project', function () {
    csSave($this, csPayload(['decision' => 'Do not proceed', 'decisionReason' => '']))
        ->assertSessionHasErrors('decisionReason');

    csSave($this, csPayload(['decision' => 'Do not proceed', 'decisionReason' => 'The venue cannot fit the set-up.']))
        ->assertSessionHasNoErrors();

    $project = $this->project->fresh(['status', 'eventSchedule']);
    expect($project->status->status_name)->toBe(ProjectStatus::CANCELLED)
        ->and($project->customer_proceed_decision)->toBe(Project::DECISION_CANCELLED)
        ->and($project->eventSchedule->schedule_status)->toBe(ProjectSchedule::STATUS_CANCELLED)
        ->and($project->billings()->count())->toBe(0)
        ->and($this->booking->fresh()->outcome->notes)->toContain('Reason for not proceeding: The venue cannot fit the set-up.');
});

test('"Rescheduled" closes the booking so the customer can book again', function () {
    csSave($this, ['outcome' => 'Rescheduled', 'summary' => 'The client asked to move it to next week.'])
        ->assertSessionHasNoErrors();

    $this->booking->refresh();
    expect($this->booking->schedule_status)->toBe(ProjectSchedule::STATUS_CANCELLED)
        ->and($this->booking->remarks)->toBe('Rescheduled: The client asked to move it to next week.')
        ->and($this->project->fresh()->customer_proceed_decision)->toBeNull();

    $this->actingAs($this->pm)
        ->get(route('project-manager.projects.show', $this->project))
        ->assertInertia(fn (Assert $page) => $page
            ->where('project.consultationAt', null)
            ->where('project.consultationNote', 'Rescheduled: The client asked to move it to next week.'));
});

/* ---------- required answers ---------- */

test('nothing is saved without the outcome, the summary and the decision', function () {
    csSave($this, csPayload(['outcome' => '']))->assertSessionHasErrors('outcome');
    csSave($this, csPayload(['summary' => '']))->assertSessionHasErrors('summary');
    csSave($this, csPayload(['decision' => '']))->assertSessionHasErrors('decision');

    expect($this->booking->fresh()->schedule_status)->toBe(ProjectSchedule::STATUS_CONFIRMED)
        ->and($this->project->fresh()->customer_proceed_decision)->toBeNull();
});

test('a custom project needs the ocular visit choice; a standard event always requires the visit', function () {
    // Standard: "not required" is ignored, because the designer always checks the venue first.
    csSave($this, csPayload(['ocularVisitRequired' => false]))->assertSessionHasNoErrors();
    expect($this->project->fresh()->ocular_visit_required)->toBeTrue();
});

test('a custom project cannot be saved without the ocular visit choice', function () {
    csCustomProject($this);

    csSave($this, csPayload(['ocularVisitRequired' => null, 'detailsChanged' => false]))->assertSessionHasErrors('ocularVisitRequired');

    csSave($this, csPayload(['ocularVisitRequired' => false, 'detailsChanged' => false]))->assertSessionHasNoErrors();
    expect($this->project->fresh()->ocular_visit_required)->toBeFalse();
});

/* ---------- other rules ---------- */

test('a consultation cannot be recorded before the customer books it', function () {
    $this->booking->delete();

    $this->actingAs($this->pm)
        ->patch(route('project-manager.projects.consultation', $this->project), csPayload())
        ->assertSessionHasErrors('outcome');
});

test('the outcome can only be recorded once the consultation has ended', function () {
    // The booking is tomorrow at 10:00.
    csSave($this, csPayload(), started: false)->assertSessionHasErrors('outcome');
    csSave($this, ['outcome' => 'Customer did not attend', 'summary' => 'No show.'], started: false)->assertSessionHasErrors('outcome');

    // Still going: started 30 minutes ago, ends in 30 minutes.
    $this->booking->update([
        'start_datetime' => now('Asia/Manila')->subMinutes(30)->format('Y-m-d H:i:s'),
        'end_datetime' => now('Asia/Manila')->addMinutes(30)->format('Y-m-d H:i:s'),
    ]);
    csSave($this, csPayload(), started: false)->assertSessionHasErrors('outcome');
    expect($this->booking->fresh()->schedule_status)->toBe(ProjectSchedule::STATUS_CONFIRMED);

    csSave($this, csPayload())->assertSessionHasNoErrors();
    expect($this->booking->fresh()->schedule_status)->toBe(ProjectSchedule::STATUS_COMPLETED);

    $this->actingAs($this->pm)
        ->get(route('project-manager.projects.show', $this->project))
        ->assertInertia(fn (Assert $page) => $page->where('project.consultationBooking', null));
});

test('with demo mode on, the outcome can be recorded before the consultation starts', function () {
    DemoMode::set(true);

    $this->actingAs($this->pm)
        ->get(route('project-manager.projects.show', $this->project))
        ->assertInertia(fn (Assert $page) => $page->where('project.consultationBooking.recordEarly', true));

    // The booking is tomorrow at 10:00.
    csSave($this, csPayload(), started: false)->assertSessionHasNoErrors();
    expect($this->booking->fresh()->schedule_status)->toBe(ProjectSchedule::STATUS_COMPLETED);
});

test('the page sends the booking, from when it can be recorded, and the earlier bookings', function () {
    $this->project->schedules()->create([
        'schedule_type' => ProjectSchedule::TYPE_CONSULTATION,
        'start_datetime' => now()->subDays(3)->toDateString().' 09:00:00',
        'end_datetime' => now()->subDays(3)->toDateString().' 10:00:00',
        'schedule_status' => ProjectSchedule::STATUS_CANCELLED,
        'remarks' => 'Rescheduled: Customer asked to move it.',
    ]);

    $this->actingAs($this->pm)
        ->get(route('project-manager.projects.show', $this->project))
        ->assertInertia(fn (Assert $page) => $page
            ->where('project.consultationBooking.startTime', '10:00')
            ->where('project.consultationBooking.mode', 'online')
            // Recording opens when the consultation ends (10:00 to 11:00).
            ->where('project.consultationBooking.recordFrom', fn ($at) => str_starts_with($at, now()->addDay()->toDateString().'T11:00:00'))
            ->where('project.consultationHistory.0.remarks', 'Rescheduled: Customer asked to move it.')
            ->where('project.requestId', $this->project->service_request_id));
});

/* ---------- event details ---------- */

test('unchanged event details leave the request as it was', function () {
    $request = $this->project->serviceRequest;

    csSave($this, csPayload(['detailsChanged' => false, 'guests' => 999, 'venue' => 'Somewhere else']))->assertSessionHasNoErrors();

    $request->refresh();
    expect($request->guest_count)->toBe(150)
        ->and($request->venue)->toBe('Grand Palace Events Hall, Quezon City')
        ->and($this->booking->fresh()->outcome->request_changes)->toBeNull();
});

test('a venue changed at the consultation drops the map place picked by the customer', function () {
    $request = $this->project->serviceRequest;
    $request->update(['venue_place_id' => 'ChIJgrand', 'venue_latitude' => 14.6507, 'venue_longitude' => 121.0494]);

    csSave($this, csPayload(['venue' => 'Somewhere else, Pasig City']))->assertSessionHasNoErrors();

    $request->refresh();
    expect($request->venue)->toBe('Somewhere else, Pasig City')
        ->and($request->venue_place_id)->toBeNull()
        ->and($request->venue_latitude)->toBeNull()
        ->and($request->venueMapUrl())->toBe('https://www.google.com/maps/search/?api=1&query=Somewhere%20else%2C%20Pasig%20City');
});

test('changed event details keep what the customer requested', function () {
    csSave($this, csPayload(['decision' => 'On hold']))->assertSessionHasNoErrors();

    $changes = $this->booking->fresh()->outcome->request_changes;
    expect($changes['guests'])->toBe(['from' => '150', 'to' => '180'])
        ->and($changes['time'])->toBe(['from' => '2:00 PM – 10:00 PM', 'to' => '3:00 PM – 11:00 PM'])
        ->and($changes['budget'])->toBe(['from' => '₱100,000 – ₱250,000', 'to' => '₱250,000 – ₱500,000'])
        ->and($changes)->not->toHaveKey('venue');

    // Changed again while on hold: the first requested value stays; a value changed back drops out.
    csSave($this, csPayload(['decision' => 'On hold', 'guests' => 200, 'budget' => '₱100,000 – ₱250,000']))->assertSessionHasNoErrors();

    $changes = $this->booking->fresh()->outcome->request_changes;
    expect($changes['guests'])->toBe(['from' => '150', 'to' => '200'])
        ->and($changes)->not->toHaveKey('budget');

    // The customer's request page shows the agreed values with what they requested.
    $this->actingAs($this->customer->user)
        ->get(route('customer.requests.summary', $this->project->service_request_id))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('request.guests', 200)
            ->where('request.changes.guests.from', '150'));
});

test('an agreed date must be at least 1 month after the consultation and not in the past', function () {
    csSave($this, csPayload(['eventDate' => now()->addDays(20)->toDateString()]))->assertSessionHasErrors('eventDate');
    csSave($this, csPayload(['eventDate' => now()->subDay()->toDateString()]))->assertSessionHasErrors('eventDate');

    csSave($this, csPayload(['eventDate' => now()->addMonthsNoOverflow(1)->addDays(2)->toDateString()]))->assertSessionHasNoErrors();
});

test('a standard event must still run the minimum hours', function () {
    csSave($this, csPayload(['startTime' => '15:00', 'endTime' => '18:00']))->assertSessionHasErrors('endTime');
});

test('a custom project can keep an exact budget, and its reservation fee follows the agreed budget', function () {
    csCustomProject($this);

    csSave($this, csPayload([
        'eventDate' => now()->addMonths(3)->toDateString(),
        'endDate' => now()->addMonths(3)->addDays(5)->toDateString(),
        'startTime' => null,
        'endTime' => null,
        'guests' => null,
        'budget' => 'exact',
        'budgetExact' => '180000',
        'ocularVisitRequired' => false,
    ]))->assertSessionHasNoErrors();

    $request = $this->project->serviceRequest->fresh();
    expect((float) $request->budget_min)->toBe(180000.0)
        ->and((float) $request->budget_max)->toBe(180000.0);

    $fee = $this->project->billings()->where('billing_type', Billing::TYPE_RESERVATION_FEE)->first();
    expect((float) $fee->amount)->toBe(18000.0);
});

/* ---------- notes file ---------- */

test('a PDF or DOCX notes file is attached to the consultation and shown to the customer', function () {
    Storage::fake();

    csSave($this, csPayload(['notesFile' => UploadedFile::fake()->create('notes.exe', 10, 'application/octet-stream')]))
        ->assertSessionHasErrors('notesFile');

    csSave($this, csPayload(['notesFile' => UploadedFile::fake()->create('Consultation notes.pdf', 200, 'application/pdf')]))
        ->assertSessionHasNoErrors();

    $file = $this->booking->fresh()->outcome->files->first();
    expect($file->file_type)->toBe('attachment')
        ->and($file->file_name)->toBe('Consultation notes.pdf');
    Storage::assertExists($file->file_path);

    $this->actingAs($this->pm)
        ->get(route('project-manager.projects.show', $this->project))
        ->assertInertia(fn (Assert $page) => $page->where('project.consultation.notesFile.name', 'Consultation notes.pdf'));

    // The customer can open it through their project's file link.
    $this->actingAs($this->customer->user)
        ->get("/customer/projects/{$this->project->project_id}/site-assessment/files/{$file->outcome_file_id}")
        ->assertOk();
});

/* ---------- on hold: the final decision ---------- */

test('an on-hold project records the final decision in the pop-up', function () {
    $decide = fn (array $data) => $this->actingAs($this->pm)->patch(route('project-manager.projects.consultation.decision', $this->project), $data);

    // Not on hold yet.
    $decide(['decision' => 'Proceed'])->assertSessionHasErrors('decision');

    csSave($this, csPayload(['decision' => 'On hold', 'detailsChanged' => false]))->assertSessionHasNoErrors();
    expect($this->project->billings()->count())->toBe(0);

    $decide(['decision' => 'On hold'])->assertSessionHasErrors('decision');
    $decide(['decision' => 'Proceed', 'ocularVisitRequired' => false])->assertSessionHasNoErrors();

    $project = $this->project->fresh();
    expect($project->customer_proceed_decision)->toBe(Project::DECISION_PROCEED)
        ->and($project->ocular_visit_required)->toBeTrue() // standard event
        ->and($project->billings()->count())->toBe(1);

    // Decided: no second decision.
    $decide(['decision' => 'Do not proceed', 'decisionReason' => 'Changed mind.'])->assertSessionHasErrors('decision');
});

test('"Do not proceed" from on hold needs a reason and cancels the project', function () {
    csSave($this, csPayload(['decision' => 'On hold', 'detailsChanged' => false]))->assertSessionHasNoErrors();
    $decide = fn (array $data) => $this->actingAs($this->pm)->patch(route('project-manager.projects.consultation.decision', $this->project), $data);

    $decide(['decision' => 'Do not proceed'])->assertSessionHasErrors('decisionReason');
    $decide(['decision' => 'Do not proceed', 'decisionReason' => 'The customer chose another supplier.'])->assertSessionHasNoErrors();

    $project = $this->project->fresh('status');
    expect($project->status->status_name)->toBe(ProjectStatus::CANCELLED)
        ->and($this->booking->fresh()->outcome->notes)->toContain('Reason for not proceeding: The customer chose another supplier.')
        ->and($this->booking->fresh()->outcome->notes)->toStartWith('Client confirmed the rustic theme');
});

test('a proceed decision is final', function () {
    csSave($this, csPayload())->assertSessionHasNoErrors();

    csSave($this, csPayload(['decision' => 'On hold']))->assertSessionHasErrors('outcome');
    expect($this->project->fresh()->customer_proceed_decision)->toBe(Project::DECISION_PROCEED);
});

/* ---------- email and meeting link ---------- */

test('the customer is emailed the consultation outcome with the reservation fee', function () {
    Mail::fake();

    csSave($this, csPayload())->assertSessionHasNoErrors();

    Mail::assertSent(NoticeMail::class, fn (NoticeMail $m) => $m->heading === 'Your consultation outcome' && isset($m->details['Reservation fee']));
});

test('the meeting link of an online consultation is emailed and saved', function () {
    Mail::fake();
    $send = fn (string $link) => $this->actingAs($this->pm)->patch(route('project-manager.projects.consultation.meeting-link', $this->project), ['link' => $link]);

    $send('')->assertSessionHasErrors('link');
    $send('meet.google.com/abc')->assertSessionHasErrors('link');
    Mail::assertNothingSent();

    $send('https://meet.google.com/abc-defg-hij')->assertSessionHasNoErrors();
    Mail::assertSent(MeetingLinkMail::class, fn (MeetingLinkMail $m) => $m->meeting['link'] === 'https://meet.google.com/abc-defg-hij');
    expect($this->booking->fresh()->meeting_link)->toBe('https://meet.google.com/abc-defg-hij');

    $this->actingAs($this->pm)->get(route('project-manager.projects.show', $this->project))
        ->assertInertia(fn (Assert $page) => $page->where('project.consultationMeeting.mode', 'Online')
            ->where('project.consultationMeeting.link', 'https://meet.google.com/abc-defg-hij'));
});

test('a sent meeting link is not emailed again by accident', function () {
    Mail::fake();
    $send = fn (string $link, bool $resend = false) => $this->actingAs($this->pm)
        ->patch(route('project-manager.projects.consultation.meeting-link', $this->project), ['link' => $link, 'resend' => $resend]);

    $send('https://meet.google.com/abc-defg-hij')->assertSessionHasNoErrors();
    expect($this->booking->fresh()->meeting_link_sent_at)->not->toBeNull();

    // Within a minute of the email: nothing goes out again, even on purpose.
    $send('https://meet.google.com/abc-defg-hij', true)->assertSessionHasErrors('link');
    $this->travel(2)->minutes();

    // The same link is refused unless it is resent on purpose; a resend must keep the link.
    $send('https://meet.google.com/abc-defg-hij')->assertSessionHasErrors(['link' => 'This is the same link you already sent.']);
    $send('https://meet.google.com/xyz-pqrs-tuv', true)->assertSessionHasErrors('link');
    Mail::assertSent(MeetingLinkMail::class, 1);

    $send('https://meet.google.com/abc-defg-hij', true)->assertSessionHasNoErrors();
    Mail::assertSent(MeetingLinkMail::class, 2);
    $this->travel(2)->minutes();

    // A changed link replaces the old one, and its email says so.
    $send('https://meet.google.com/xyz-pqrs-tuv')->assertSessionHasNoErrors();
    Mail::assertSent(MeetingLinkMail::class, fn (MeetingLinkMail $m) => $m->meeting['link'] === 'https://meet.google.com/xyz-pqrs-tuv' && $m->meeting['changed'] === true);
    expect($this->booking->fresh()->meeting_link)->toBe('https://meet.google.com/xyz-pqrs-tuv');

    $this->actingAs($this->pm)->get(route('project-manager.projects.show', $this->project))
        ->assertInertia(fn (Assert $page) => $page->whereType('project.consultationMeeting.sentAt', 'string'));
});

test('a face-to-face consultation gets no meeting link', function () {
    Mail::fake();
    $this->booking->update(['meeting_mode' => 'face_to_face']);

    $this->actingAs($this->pm)
        ->patch(route('project-manager.projects.consultation.meeting-link', $this->project), ['link' => 'https://meet.google.com/abc-defg-hij'])
        ->assertSessionHasErrors('link');

    Mail::assertNothingSent();
});
test('"Customer did not attend" cancels the project and asks the customer to send a new request', function () {
    Mail::fake();

    csSave($this, ['outcome' => 'Customer did not attend', 'summary' => 'Nobody joined the call.'])->assertSessionHasNoErrors();

    expect($this->booking->fresh()->schedule_status)->toBe(ProjectSchedule::STATUS_CANCELLED)
        ->and($this->project->fresh()->current_status_id)->toBe(ProjectStatus::idFor(ProjectStatus::CANCELLED));

    Mail::assertSent(App\Mail\CustomerNoticeMail::class, fn (App\Mail\CustomerNoticeMail $m) => $m->heading === 'Your project was cancelled'
        && $m->buttonUrl === route('customer.new-request'));
});

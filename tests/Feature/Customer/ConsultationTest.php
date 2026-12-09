<?php

use App\Enums\Role;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\EventType;
use App\Models\Project;
use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;
use App\Models\ServiceRequest;
use App\Models\User;
use Database\Seeders\ServiceAssetSeeder;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Customer books, reschedules and cancels a consultation.
 * "Today" is fixed at Monday, Nov 16, 2026 (Manila), and the request was approved that
 * morning, so the booking week runs from Tuesday, Nov 17 to Monday, Nov 23.
 * Nov 22 is a Sunday.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(ServiceAssetSeeder::class);
    Carbon::setTestNow(Carbon::parse('2026-11-16 10:00', 'Asia/Manila'));

    [$this->user, $this->customer] = csCustomer();
    $this->project = csProject($this->customer);
});

afterEach(fn () => Carbon::setTestNow());

/** @return array{0: User, 1: Customer} */
function csCustomer(): array
{
    $user = User::factory()->create(['role' => Role::Customer]);

    return [$user, Customer::create([
        'user_id' => $user->id,
        'first_name' => 'Andrea',
        'last_name' => 'Santos',
        'contact_number' => uniqueMobile(),
    ])];
}

function csProjectManager(): Employee
{
    return Employee::query()->first() ?? Employee::create([
        'position_id' => EmployeePosition::where('position_name', 'Project Manager')->value('position_id'),
        'first_name' => 'Paolo',
        'last_name' => 'Reyes',
        'contact_number' => '09181112222',
        'email' => 'pm@example.com',
    ]);
}

/** An approved standard request on Jan 16, 2027, with its project in the given status. */
function csProject(Customer $customer, string $status = ProjectStatus::CONSULTATION, string $eventDate = '2027-01-16'): Project
{
    $request = ServiceRequest::create([
        'customer_id' => $customer->customer_id,
        'request_type' => ServiceRequest::TYPE_STANDARD,
        'event_type_id' => EventType::where('event_type_name', 'Wedding')->value('event_type_id'),
        'request_date' => '2026-11-10',
        'start_date' => $eventDate,
        'end_date' => $eventDate,
        'event_start_time' => '14:00',
        'event_end_time' => '22:00',
        'venue' => 'Garden Pavilion, Tagaytay',
        'guest_count' => 150,
        'budget_min' => 250000,
        'budget_max' => 500000,
        'request_status' => ServiceRequest::STATUS_APPROVED,
        'reviewed_at' => '2026-11-16 09:00',
    ]);

    $project = Project::create([
        'service_request_id' => $request->service_request_id,
        'project_manager_id' => csProjectManager()->employee_id,
        'current_status_id' => ProjectStatus::idFor($status),
    ]);

    $project->schedules()->create([
        'schedule_type' => ProjectSchedule::TYPE_EVENT,
        'start_datetime' => "{$eventDate} 14:00",
        'end_datetime' => "{$eventDate} 22:00",
        'schedule_status' => ProjectSchedule::STATUS_TENTATIVE,
    ]);

    return $project;
}

function csBook(array $overrides = []): array
{
    return array_merge(['date' => '2026-11-23', 'time' => '09:00', 'meetingMode' => 'online'], $overrides);
}

function csUrl(Project $project, string $action = ''): string
{
    return "/customer/projects/{$project->project_id}/consultation".($action ? "/{$action}" : '');
}

/** The project's consultation rows, oldest first. */
function csConsultations(Project $project)
{
    return $project->schedules()->where('schedule_type', ProjectSchedule::TYPE_CONSULTATION)->orderBy('schedule_id')->get();
}

/* ---------------- My Projects and the folder ---------------- */

test('my projects lists the customer\'s own requests, approved and pending, and nobody else\'s', function () {
    ServiceRequest::create([
        'customer_id' => $this->customer->customer_id,
        'request_type' => ServiceRequest::TYPE_CUSTOM,
        'project_title' => 'Christmas mall center display',
        'request_date' => '2026-11-15',
        'start_date' => '2027-02-01',
        'end_date' => '2027-02-10',
        'venue' => 'SM Megamall Atrium',
        'budget_min' => 100000,
        'budget_max' => 250000,
    ]);
    [, $other] = csCustomer();
    csProject($other);

    inertiaPage($this->actingAs($this->user), '/customer/projects')
        ->assertInertia(fn (Assert $page) => $page
            ->component('customer/projects')
            ->has('items', 2)
            ->where('items.0.projectId', null)
            ->where('items.0.requestStatus', 'pending')
            ->where('items.1.projectId', $this->project->project_id)
            ->where('items.1.status.name', 'Consultation')
            ->where('items.1.status.phase', 'Planning'));
});

test('a customer cannot open someone else\'s project', function () {
    [$otherUser] = csCustomer();

    customerProjectPage($this->actingAs($otherUser), $this->project)->assertNotFound();
    $this->actingAs($otherUser)->post(csUrl($this->project), csBook())->assertNotFound();
});

test('the folder offers Monday to Saturday slots within the booking week, without taken ones', function () {
    // Another customer's consultation takes Nov 23, 10:00.
    [, $other] = csCustomer();
    csProject($other)->schedules()->create([
        'schedule_type' => ProjectSchedule::TYPE_CONSULTATION,
        'start_datetime' => '2026-11-23 10:00',
        'end_datetime' => '2026-11-23 11:00',
        'schedule_status' => ProjectSchedule::STATUS_CONFIRMED,
    ]);

    customerProjectPage($this->actingAs($this->user), $this->project)
        ->assertInertia(fn (Assert $page) => $page
            ->component('customer/project-show')
            ->where('consultation.canBook', true)
            ->where('consultation.officeAddress', fn (string $address) => str_starts_with($address, "GR3AT A's office, "))
            ->where('rules.earliestDate', '2026-11-17')
            ->where('rules.latestDate', '2026-11-23')
            ->where('rules.bookBy', '2026-11-23')
            ->missing('availableSlots.2026-11-16') // today
            ->missing('availableSlots.2026-11-22') // Sunday
            ->where('availableSlots.2026-11-23', ['09:00', '11:00', '12:00', '13:00', '14:00', '15:00', '16:00'])
            ->has('availableSlots.2026-11-21', 8)
            ->missing('availableSlots.2026-11-24')); // after the booking week
});

/* ---------------- Booking ---------------- */

test('a booking is saved as confirmed, with the meeting mode and place', function () {
    $this->actingAs($this->user)
        ->post(csUrl($this->project), csBook(['meetingMode' => 'face_to_face', 'meetingPlace' => "  Café Lorenzo,\n SM Fairview,  Quezon City "]))
        ->assertSessionHasNoErrors();

    $booking = csConsultations($this->project)->sole();

    expect($booking->schedule_status)->toBe(ProjectSchedule::STATUS_CONFIRMED)
        ->and($booking->meeting_mode)->toBe(ProjectSchedule::MODE_FACE_TO_FACE)
        ->and($booking->meeting_place)->toBe('Café Lorenzo, SM Fairview, Quezon City')
        ->and($booking->start_datetime->format('Y-m-d H:i'))->toBe('2026-11-23 09:00')
        ->and($booking->end_datetime->format('Y-m-d H:i'))->toBe('2026-11-23 10:00');
});

test('a booking must follow the slot rules', function (array $data, string $field) {
    $this->actingAs($this->user)->post(csUrl($this->project), csBook($data))->assertSessionHasErrors($field);

    expect(csConsultations($this->project))->toHaveCount(0);
})->with([
    'today' => [['date' => '2026-11-16'], 'time'],
    'a Sunday' => [['date' => '2026-11-22'], 'time'],
    'before 9 AM' => [['time' => '08:00'], 'time'],
    'at 5 PM' => [['time' => '17:00'], 'time'],
    'after the booking week' => [['date' => '2026-11-24'], 'time'],
    'no meeting mode' => [['meetingMode' => ''], 'meetingMode'],
    'an unknown meeting mode' => [['meetingMode' => 'phone'], 'meetingMode'],
    'no date' => [['date' => ''], 'date'],
    'face to face without a place' => [['meetingMode' => 'face_to_face', 'meetingPlace' => '   '], 'meetingPlace'],
    'a place that is too long' => [['meetingMode' => 'face_to_face', 'meetingPlace' => str_repeat('a', 256)], 'meetingPlace'],
]);

test('an online booking keeps no place', function () {
    $this->actingAs($this->user)
        ->post(csUrl($this->project), csBook(['meetingMode' => 'online', 'meetingPlace' => 'Somewhere']))
        ->assertSessionHasNoErrors();

    expect(csConsultations($this->project)->sole()->meeting_place)->toBeNull();
});

test('rescheduling can change the meeting place', function () {
    $this->actingAs($this->user)->post(csUrl($this->project), csBook(['meetingMode' => 'face_to_face', 'meetingPlace' => 'Café Lorenzo, Quezon City']));

    $this->actingAs($this->user)
        ->patch(csUrl($this->project, 'reschedule'), csBook([
            'date' => '2026-11-21',
            'meetingMode' => 'face_to_face',
            'meetingPlace' => "GR3AT A's office, Altezza, Deparo, Caloocan City, Philippines",
            'reason' => 'Closer to the office.',
        ]))
        ->assertSessionHasNoErrors();

    [$old, $new] = csConsultations($this->project)->all();

    expect($old->meeting_place)->toBe('Café Lorenzo, Quezon City')
        ->and($new->meeting_place)->toBe("GR3AT A's office, Altezza, Deparo, Caloocan City, Philippines");
});

test("an ocular visit at the same hour doesn't take the consultation slot (a different team)", function () {
    [, $other] = csCustomer();
    csProject($other)->schedules()->create([
        'schedule_type' => ProjectSchedule::TYPE_OCULAR_VISIT,
        'start_datetime' => '2026-11-23 08:30',
        'end_datetime' => '2026-11-23 10:30',
        'schedule_status' => ProjectSchedule::STATUS_CONFIRMED,
    ]);

    $this->actingAs($this->user)->post(csUrl($this->project), csBook(['time' => '10:00']))->assertSessionHasNoErrors();
});

test('only one consultation can be booked at a time', function () {
    $this->actingAs($this->user)->post(csUrl($this->project), csBook())->assertSessionHasNoErrors();
    $this->actingAs($this->user)->post(csUrl($this->project), csBook(['time' => '13:00']))->assertSessionHasErrors('consultation');

    expect(csConsultations($this->project))->toHaveCount(1);
});

test('a consultation cannot be booked once the project has left the consultation stage', function () {
    $booked = csProject($this->customer, ProjectStatus::BOOKED);

    $this->actingAs($this->user)->post(csUrl($booked), csBook())->assertSessionHasErrors('consultation');
});

/* ---------------- Reschedule and cancel ---------------- */

test('rescheduling needs a reason and keeps the old booking as cancelled', function () {
    $this->actingAs($this->user)->post(csUrl($this->project), csBook());

    $this->actingAs($this->user)
        ->patch(csUrl($this->project, 'reschedule'), csBook(['date' => '2026-11-21', 'time' => '14:00']))
        ->assertSessionHasErrors('reason');

    $this->actingAs($this->user)
        ->patch(csUrl($this->project, 'reschedule'), csBook(['date' => '2026-11-21', 'time' => '14:00', 'reason' => 'Out of town that day.']))
        ->assertSessionHasNoErrors();

    [$old, $new] = csConsultations($this->project)->all();

    expect($old->schedule_status)->toBe(ProjectSchedule::STATUS_CANCELLED)
        ->and($old->remarks)->toBe('Rescheduled: Out of town that day.')
        ->and($old->changed_by)->toBe($this->user->id)
        ->and($new->schedule_status)->toBe(ProjectSchedule::STATUS_CONFIRMED)
        ->and($new->start_datetime->format('Y-m-d H:i'))->toBe('2026-11-21 14:00');
});

test('cancelling needs a reason, and a new consultation can be booked afterwards', function () {
    $this->actingAs($this->user)->post(csUrl($this->project), csBook());

    $this->actingAs($this->user)->patch(csUrl($this->project, 'cancel'), ['reason' => ''])->assertSessionHasErrors('reason');
    $this->actingAs($this->user)->patch(csUrl($this->project, 'cancel'), ['reason' => 'Still deciding on the venue.'])->assertSessionHasNoErrors();

    expect(csConsultations($this->project)->sole())
        ->schedule_status->toBe(ProjectSchedule::STATUS_CANCELLED)
        ->remarks->toBe('Cancelled: Still deciding on the venue.');

    // The cancelled slot is free again.
    $this->actingAs($this->user)->post(csUrl($this->project), csBook())->assertSessionHasNoErrors();
});

test('changes are allowed until the day before the appointment', function () {
    $this->actingAs($this->user)->post(csUrl($this->project), csBook()); // Nov 23, 9:00

    Carbon::setTestNow(Carbon::parse('2026-11-22 20:00', 'Asia/Manila'));
    customerProjectPage($this->actingAs($this->user), $this->project)
        ->assertInertia(fn (Assert $page) => $page->where('consultation.canChange', true));

    Carbon::setTestNow(Carbon::parse('2026-11-23 07:00', 'Asia/Manila'));
    customerProjectPage($this->actingAs($this->user), $this->project)
        ->assertInertia(fn (Assert $page) => $page->where('consultation.canChange', false));
    $this->actingAs($this->user)->patch(csUrl($this->project, 'cancel'), ['reason' => 'Sick.'])->assertSessionHasErrors('consultation');
});

test('the meeting link our team sent shows on the booked consultation until it ends', function () {
    $this->actingAs($this->user)->post(csUrl($this->project), csBook()); // Nov 23, 9:00 - 10:00, online
    $page = fn () => customerProjectPage($this->actingAs($this->user), $this->project);

    $page()->assertInertia(fn (Assert $p) => $p->where('consultation.current.meetingLink', null));

    csConsultations($this->project)->first()->update(['meeting_link' => 'https://meet.google.com/abc-defg-hij', 'meeting_link_sent_at' => now()]);
    $page()->assertInertia(fn (Assert $p) => $p
        ->where('consultation.current.meetingLink', 'https://meet.google.com/abc-defg-hij')
        ->whereType('consultation.current.meetingLinkSentAt', 'string'));

    // After the meeting ends, the link is no longer offered.
    Carbon::setTestNow(Carbon::parse('2026-11-23 10:30', 'Asia/Manila'));
    $page()->assertInertia(fn (Assert $p) => $p->where('consultation.current.meetingLink', null));
});

test('nothing to reschedule or cancel without a booking', function () {
    $this->actingAs($this->user)
        ->patch(csUrl($this->project, 'cancel'), ['reason' => 'Changed my mind.'])
        ->assertSessionHasErrors('consultation');
});

/* ---------------- The booking week ---------------- */

test('rescheduling must stay within the booking week', function () {
    $this->actingAs($this->user)->post(csUrl($this->project), csBook())->assertSessionHasNoErrors();

    $this->actingAs($this->user)
        ->patch(csUrl($this->project, 'reschedule'), csBook(['date' => '2026-11-24', 'reason' => 'Busy that week.']))
        ->assertSessionHasErrors('time');
});

test('booking closes once the booking week is over', function () {
    Carbon::setTestNow(Carbon::parse('2026-11-24 10:00', 'Asia/Manila'));

    $this->actingAs($this->user)->post(csUrl($this->project), csBook(['date' => '2026-11-25']))->assertSessionHasErrors('consultation');
    expect(csConsultations($this->project))->toHaveCount(0);
});

test("a slot taken by another Project Manager's appointment is still free", function () {
    [, $other] = csCustomer();
    $otherPm = Employee::create([
        'position_id' => EmployeePosition::where('position_name', 'Project Manager')->value('position_id'),
        'first_name' => 'Lea',
        'last_name' => 'Cruz',
        'contact_number' => '09181113333',
        'email' => 'lea@example.com',
    ]);
    $otherProject = csProject($other);
    $otherProject->update(['project_manager_id' => $otherPm->employee_id]);
    $otherProject->schedules()->create([
        'schedule_type' => ProjectSchedule::TYPE_CONSULTATION,
        'start_datetime' => '2026-11-23 09:00',
        'end_datetime' => '2026-11-23 10:00',
        'schedule_status' => ProjectSchedule::STATUS_CONFIRMED,
    ]);

    $this->actingAs($this->user)->post(csUrl($this->project), csBook())->assertSessionHasNoErrors();
});

test('an unbooked project is reminded 2 days before the week ends, then cancelled after it', function () {
    Illuminate\Support\Facades\Mail::fake();
    $this->user->forceFill(['email' => 'andrea@example.com'])->save();
    $deadlines = app(App\Services\ConsultationDeadlines::class);

    // Nov 21: the week ends on Nov 23.
    Carbon::setTestNow(Carbon::parse('2026-11-21 08:00', 'Asia/Manila'));
    expect($deadlines->remind())->toBe(1)
        ->and($deadlines->cancelUnbooked())->toBe(0);
    Illuminate\Support\Facades\Mail::assertSent(App\Mail\CustomerNoticeMail::class, fn ($m) => $m->hasTo('andrea@example.com') && $m->badge === 'Reminder');

    // Nov 23, the last day: not cancelled yet.
    Carbon::setTestNow(Carbon::parse('2026-11-23 23:00', 'Asia/Manila'));
    expect($deadlines->cancelUnbooked())->toBe(0);

    // Nov 24: cancelled, and the customer is asked to send a new request.
    Carbon::setTestNow(Carbon::parse('2026-11-24 00:15', 'Asia/Manila'));
    expect($deadlines->cancelUnbooked())->toBe(1)
        ->and($this->project->fresh()->current_status_id)->toBe(ProjectStatus::idFor(ProjectStatus::CANCELLED));
    Illuminate\Support\Facades\Mail::assertSent(App\Mail\CustomerNoticeMail::class, fn ($m) => $m->heading === 'Your project was cancelled' && $m->buttonUrl === route('customer.new-request'));
});

test('a booked project is neither reminded nor cancelled', function () {
    Illuminate\Support\Facades\Mail::fake();
    $this->actingAs($this->user)->post(csUrl($this->project), csBook())->assertSessionHasNoErrors();
    $deadlines = app(App\Services\ConsultationDeadlines::class);

    Carbon::setTestNow(Carbon::parse('2026-11-21 08:00', 'Asia/Manila'));
    expect($deadlines->remind())->toBe(0);

    Carbon::setTestNow(Carbon::parse('2026-11-24 00:15', 'Asia/Manila'));
    expect($deadlines->cancelUnbooked())->toBe(0)
        ->and($this->project->fresh()->current_status_id)->toBe(ProjectStatus::idFor(ProjectStatus::CONSULTATION));
});

test("the evening before, the customer is reminded of tomorrow's consultation", function () {
    Illuminate\Support\Facades\Mail::fake();
    $this->user->forceFill(['email' => 'andrea@example.com'])->save();
    $this->actingAs($this->user)
        ->post(csUrl($this->project), csBook(['meetingMode' => 'face_to_face', 'meetingPlace' => 'Café Lorenzo, Quezon City']))
        ->assertSessionHasNoErrors(); // Nov 23, 9:00 AM
    $reminders = app(App\Services\ConsultationReminders::class);

    // Two days before: nothing yet.
    Carbon::setTestNow(Carbon::parse('2026-11-21 18:00', 'Asia/Manila'));
    expect($reminders->sendForTomorrow())->toBe(0);

    // The evening before.
    Carbon::setTestNow(Carbon::parse('2026-11-22 18:00', 'Asia/Manila'));
    expect($reminders->sendForTomorrow())->toBe(1);
    Illuminate\Support\Facades\Mail::assertSent(App\Mail\CustomerNoticeMail::class, fn (App\Mail\CustomerNoticeMail $m) => $m->hasTo('andrea@example.com')
        && $m->heading === 'Your consultation is tomorrow'
        && in_array(['Place', 'Café Lorenzo, Quezon City'], $m->rows, true)
        && in_array(['Time', '9:00 AM – 10:00 AM'], $m->rows, true));
});

test('a cancelled consultation gets no reminder', function () {
    Illuminate\Support\Facades\Mail::fake();
    $this->actingAs($this->user)->post(csUrl($this->project), csBook());
    $this->actingAs($this->user)->patch(csUrl($this->project, 'cancel'), ['reason' => 'Still deciding.'])->assertSessionHasNoErrors();

    Carbon::setTestNow(Carbon::parse('2026-11-22 18:00', 'Asia/Manila'));
    expect(app(App\Services\ConsultationReminders::class)->sendForTomorrow())->toBe(0);
});

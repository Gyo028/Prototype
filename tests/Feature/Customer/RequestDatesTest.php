<?php

use App\Enums\Role;
use App\Models\Customer;
use App\Models\EventType;
use App\Models\ProjectSchedule;
use App\Models\ProjectStatus;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\EventDates;
use App\Services\Holidays;
use App\Services\RequestDates;
use App\Support\EventTimes;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * The request form's dates: 1 month (custom: 2 weeks) to 1 year ahead, no regular
 * holidays and no fully booked days (3 approved standard events) for a standard event,
 * custom dates as a target only, and events that run past midnight.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(DatabaseSeeder::class);

    $this->user = User::factory()->create(['role' => Role::Customer]);
    Customer::create([
        'user_id' => $this->user->id,
        'first_name' => 'Andrea',
        'last_name' => 'Santos',
        'contact_number' => uniqueMobile(),
    ]);
});

afterEach(function () {
    Carbon::setTestNow();
});

/** The first day from the given one that is not a holiday and has no events. */
function rdOpenDay(Carbon $from): Carbon
{
    $day = $from->copy();
    while (Holidays::isHoliday($day) || (EventDates::eventsPerDay($day, $day)[$day->toDateString()] ?? 0) > 0) {
        $day->addDay();
    }

    return $day;
}

function rdStandard(array $overrides = []): array
{
    return array_merge([
        'requestType' => 'standard',
        'eventTypeId' => EventType::query()->where('status', 'active')->value('event_type_id'),
        'eventDate' => rdOpenDay(RequestDates::earliest(ServiceRequest::TYPE_STANDARD)->addDays(10))->toDateString(),
        'eventStartTime' => '14:00',
        'eventEndTime' => '22:00',
        'venue' => 'Grand Palace Events Hall, Quezon City',
        'guests' => 150,
        'budget' => '₱250,000 – ₱500,000',
    ], $overrides);
}

/** Puts the event of `$count` approved, not cancelled standard projects on one day (with the given times). */
function rdFillDay(string $day, int $count, string $from = '14:00', string $to = '22:00'): void
{
    $events = ProjectSchedule::query()
        ->where('schedule_type', ProjectSchedule::TYPE_EVENT)
        ->whereIn('schedule_status', ProjectSchedule::ACTIVE_STATUSES)
        ->whereHas('project', fn ($q) => $q
            ->whereNotIn('current_status_id', [ProjectStatus::idFor(ProjectStatus::CANCELLED)])
            ->whereHas('serviceRequest', fn ($r) => $r->where('request_type', ServiceRequest::TYPE_STANDARD)))
        ->take($count)
        ->get();

    expect($events)->toHaveCount($count);

    $events->each->update([
        'start_datetime' => "{$day} {$from}:00",
        'end_datetime' => EventTimes::endDate($day, $from, $to)." {$to}:00",
    ]);
}

test('the form gets the date limits, the holidays and the fully booked days', function () {
    $day = rdOpenDay(RequestDates::earliest(ServiceRequest::TYPE_STANDARD)->addDays(20))->toDateString();
    rdFillDay($day, EventDates::perDay());

    $this->actingAs($this->user)
        ->get(route('customer.new-request'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('dates.standard.earliest', RequestDates::earliest(ServiceRequest::TYPE_STANDARD)->toDateString())
            ->where('dates.standard.latest', RequestDates::latest()->toDateString())
            ->where('dates.custom.earliest', RequestDates::earliest(ServiceRequest::TYPE_CUSTOM)->toDateString())
            ->where('dates.perDay', EventDates::perDay())
            ->where('dates.fullDays', fn ($days) => collect($days)->contains($day))
            ->where('dates.holidays', fn ($holidays) => collect($holidays)->contains('Christmas Day')));
});

test('the earliest date is 1 month ahead (custom: 2 weeks) in Manila time', function () {
    Carbon::setTestNow(Carbon::parse('2027-01-31 07:00', 'Asia/Manila')); // still January 30 in UTC

    // A month from January 31 is the last day of February.
    expect(RequestDates::earliest(ServiceRequest::TYPE_STANDARD)->toDateString())->toBe('2027-02-28')
        ->and(RequestDates::earliest(ServiceRequest::TYPE_CUSTOM)->toDateString())->toBe('2027-02-14')
        ->and(RequestDates::latest()->toDateString())->toBe('2028-01-31');
});

test('an event date less than 1 month away is refused', function () {
    $this->actingAs($this->user)
        ->post(route('customer.new-request.store'), rdStandard(['eventDate' => RequestDates::earliest(ServiceRequest::TYPE_STANDARD)->subDay()->toDateString()]))
        ->assertSessionHasErrors(['eventDate' => 'The event date must be at least 1 month from today.']);
});

test('a regular holiday cannot be the event date', function () {
    $holiday = array_key_first(Holidays::between(RequestDates::earliest(ServiceRequest::TYPE_STANDARD), RequestDates::latest()));

    $this->actingAs($this->user)
        ->post(route('customer.new-request.store'), rdStandard(['eventDate' => $holiday]))
        ->assertSessionHasErrors(['eventDate' => Carbon::parse($holiday)->format('M j, Y').' is a holiday ('.Holidays::name($holiday).'). Pick another date.']);

    expect(ServiceRequest::query()->where('venue', 'Grand Palace Events Hall, Quezon City')->exists())->toBeFalse();
});

test('a Sunday can be the event date', function () {
    $sunday = rdOpenDay(RequestDates::earliest(ServiceRequest::TYPE_STANDARD)->next(Carbon::SUNDAY));
    while (! $sunday->isSunday()) {
        $sunday = rdOpenDay($sunday->next(Carbon::SUNDAY));
    }

    $this->actingAs($this->user)
        ->post(route('customer.new-request.store'), rdStandard(['eventDate' => $sunday->toDateString()]))
        ->assertSessionHasNoErrors();
});

test('the event date can be up to 1 year from today', function () {
    $this->actingAs($this->user)
        ->post(route('customer.new-request.store'), rdStandard(['eventDate' => RequestDates::latest()->addDay()->toDateString()]))
        ->assertSessionHasErrors(['eventDate' => 'The event date can be up to 1 year from today.']);
});

test('a day with 3 approved events is fully booked; 2 leave room', function () {
    $day = rdOpenDay(RequestDates::earliest(ServiceRequest::TYPE_STANDARD)->addDays(15))->toDateString();

    rdFillDay($day, EventDates::perDay() - 1);
    $this->actingAs($this->user)
        ->post(route('customer.new-request.store'), rdStandard(['eventDate' => $day]))
        ->assertSessionHasNoErrors();

    // The new request is pending, so it doesn't take a booking; a third approved event fills the day.
    rdFillDay($day, EventDates::perDay());
    $this->actingAs($this->user)
        ->post(route('customer.new-request.store'), rdStandard(['eventDate' => $day]))
        ->assertSessionHasErrors(['eventDate' => Carbon::parse($day)->format('M j, Y').' is fully booked. Pick another date.']);
});

test('a custom project\'s dates are a target: holidays and fully booked days can be picked', function () {
    $start = rdOpenDay(RequestDates::earliest(ServiceRequest::TYPE_CUSTOM)->addDays(5));
    rdFillDay($start->copy()->addDays(3)->toDateString(), EventDates::perDay());
    $holiday = array_key_first(Holidays::between(RequestDates::earliest(ServiceRequest::TYPE_CUSTOM), RequestDates::latest()));

    $custom = fn (string $from, string $to) => [
        'requestType' => 'custom',
        'projectTitle' => 'Christmas mall center display',
        'startDate' => $from,
        'endDate' => $to,
        'venue' => 'SM Mall, Main Atrium',
        'budget' => 'Above ₱500,000',
    ];

    // A run through a fully booked day.
    $this->actingAs($this->user)
        ->post(route('customer.new-request.store'), $custom($start->toDateString(), $start->copy()->addDays(6)->toDateString()))
        ->assertSessionHasNoErrors();

    // Starting on a holiday.
    $this->actingAs($this->user)
        ->post(route('customer.new-request.store'), $custom($holiday, $holiday))
        ->assertSessionHasNoErrors();
});

test('approved custom projects never fill a day for a standard event', function () {
    $day = rdOpenDay(RequestDates::earliest(ServiceRequest::TYPE_STANDARD)->addDays(30))->toDateString();

    // Every approved custom project's event goes on the day: no booking is taken.
    $moved = ProjectSchedule::query()
        ->where('schedule_type', ProjectSchedule::TYPE_EVENT)
        ->whereIn('schedule_status', ProjectSchedule::ACTIVE_STATUSES)
        ->whereHas('project', fn ($q) => $q
            ->whereNotIn('current_status_id', [ProjectStatus::idFor(ProjectStatus::CANCELLED)])
            ->whereHas('serviceRequest', fn ($r) => $r->where('request_type', ServiceRequest::TYPE_CUSTOM)))
        ->update(['start_datetime' => "{$day} 00:00:00", 'end_datetime' => "{$day} 23:59:59"]);

    $one = Carbon::parse($day);
    expect(EventDates::eventsPerDay($one, $one)[$day] ?? 0)->toBe(0)
        // The Project Manager still sees them.
        ->and(EventDates::eventsPerDay($one, $one, null, ServiceRequest::TYPE_CUSTOM)[$day] ?? 0)->toBe($moved);

    $this->actingAs($this->user)
        ->post(route('customer.new-request.store'), rdStandard(['eventDate' => $day]))
        ->assertSessionHasNoErrors();
});

test('an event can run past midnight, ending by 2:00 AM', function (string $from, string $to, ?string $error) {
    $response = $this->actingAs($this->user)
        ->post(route('customer.new-request.store'), rdStandard(['eventStartTime' => $from, 'eventEndTime' => $to]));

    $error === null ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors(['eventEndTime' => $error]);
})->with([
    '6:00 PM to 2:00 AM' => ['18:00', '02:00', null],
    '8:00 PM to 2:00 AM' => ['20:00', '02:00', null],
    'ends at 3:00 AM' => ['20:00', '03:00', 'An event that runs past midnight must end by 2:00 AM.'],
    'shorter than 6 hours' => ['21:00', '02:00', 'The event must run at least 6 hours.'],
    'ends before it starts, same day' => ['14:00', '12:00', 'An event that runs past midnight must end by 2:00 AM.'],
]);

test('an event past midnight keeps one event date; only its calendar entry ends the next day', function () {
    $request = new ServiceRequest([
        'request_type' => ServiceRequest::TYPE_STANDARD,
        'start_date' => '2027-03-13',
        'end_date' => '2027-03-13',
        'event_start_time' => '18:00:00',
        'event_end_time' => '02:00:00',
    ]);

    expect($request->eventSpan())->toBe(['start_datetime' => '2027-03-13 18:00:00', 'end_datetime' => '2027-03-14 02:00:00']);
});

test('an event past midnight takes a booking on its start date only', function () {
    $day = rdOpenDay(RequestDates::earliest(ServiceRequest::TYPE_STANDARD)->addDays(25));
    $next = $day->copy()->addDay();
    rdFillDay($day->toDateString(), EventDates::perDay(), '18:00', '02:00');

    $counts = EventDates::eventsPerDay($day, $next);

    expect($counts[$day->toDateString()] ?? 0)->toBe(EventDates::perDay())
        ->and($counts[$next->toDateString()] ?? 0)->toBe(0)
        ->and(EventDates::fullDays($day, $next))->toBe([$day->toDateString()]);
});

test('Eid\'l Fitr and Eid\'l Adha come from the proclaimed list', function () {
    expect(Holidays::name('2026-05-27'))->toBe("Eid'l Adha")
        ->and(Holidays::name('2027-03-26'))->toBe('Good Friday')
        ->and(Holidays::name('2027-08-30'))->toBe('National Heroes Day');
});

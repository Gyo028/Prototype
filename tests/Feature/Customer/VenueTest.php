<?php

use App\Enums\Role;
use App\Models\Customer;
use App\Models\EventType;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\Holidays;
use App\Services\RequestDates;
use Database\Seeders\ServiceAssetSeeder;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * The venue field's suggestions (Google Places, through VenuePlaces) and the venue's
 * map location saved with the request.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->seed(ServiceAssetSeeder::class);
    Cache::flush();
    config(['services.google_maps.key' => 'test-key']);

    $this->user = User::factory()->create(['role' => Role::Customer]);
    Customer::create([
        'user_id' => $this->user->id,
        'first_name' => 'Andrea',
        'last_name' => 'Santos',
        'contact_number' => uniqueMobile(),
    ]);
});

const VN_PLACE_ID = 'ChIJ_test_place_id_SMX';

function vnFakeGoogle(): void
{
    Http::fake([
        'places.googleapis.com/v1/places:autocomplete' => Http::response(['suggestions' => [
            ['placePrediction' => [
                'placeId' => VN_PLACE_ID,
                'text' => ['text' => 'SMX Convention Center Manila, Seashell Lane, Pasay, Metro Manila, Philippines'],
                'structuredFormat' => [
                    'mainText' => ['text' => 'SMX Convention Center Manila'],
                    'secondaryText' => ['text' => 'Seashell Lane, Pasay, Metro Manila, Philippines'],
                ],
            ]],
        ]]),
        'places.googleapis.com/v1/places/*' => Http::response([
            'id' => VN_PLACE_ID,
            'displayName' => ['text' => 'SMX Convention Center Manila'],
            'formattedAddress' => 'Seashell Ln, Pasay, 1300 Metro Manila, Philippines',
            'location' => ['latitude' => 14.5352, 'longitude' => 120.9831],
        ]),
    ]);
}

test('suggestions come from Google, for places in the Philippines', function () {
    vnFakeGoogle();

    $this->actingAs($this->user)
        ->getJson('/customer/venues?q=SMX+Conv&session=abc-123')
        ->assertOk()
        ->assertJson(['suggestions' => [[
            'placeId' => VN_PLACE_ID,
            'name' => 'SMX Convention Center Manila',
            'address' => 'Seashell Lane, Pasay, Metro Manila, Philippines',
        ]]]);

    Http::assertSent(fn (ClientRequest $r) => $r->url() === 'https://places.googleapis.com/v1/places:autocomplete'
        && $r->hasHeader('X-Goog-Api-Key', 'test-key')
        && $r['includedRegionCodes'] === ['ph']
        && $r['sessionToken'] === 'abc-123');
});

test('a session token Google would reject is left out, so the search still works', function () {
    vnFakeGoogle();

    $this->actingAs($this->user)
        ->getJson('/customer/venues?q=SMX+Conv&session=1765150000000-0.123456789')
        ->assertOk()
        ->assertJsonPath('suggestions.0.placeId', VN_PLACE_ID);

    Http::assertSent(fn (ClientRequest $r) => ! isset($r['sessionToken']));
});

test('the same search is answered from the cache, without another call', function () {
    vnFakeGoogle();

    $this->actingAs($this->user)->getJson('/customer/venues?q=SMX+Conv&session=a')->assertOk();
    $this->actingAs($this->user)->getJson('/customer/venues?q=smx  conv&session=b')->assertOk();

    Http::assertSentCount(1);
});

test('a picked place gives its address and coordinates', function () {
    vnFakeGoogle();

    $this->actingAs($this->user)
        ->getJson('/customer/venues/'.VN_PLACE_ID.'?session=abc-123')
        ->assertOk()
        ->assertJson(['place' => [
            'placeId' => VN_PLACE_ID,
            'name' => 'SMX Convention Center Manila',
            'address' => 'Seashell Ln, Pasay, 1300 Metro Manila, Philippines',
            'latitude' => 14.5352,
            'longitude' => 120.9831,
        ]]);

    Http::assertSent(fn (ClientRequest $r) => str_starts_with($r->url(), 'https://places.googleapis.com/v1/places/'.VN_PLACE_ID)
        && $r->hasHeader('X-Goog-FieldMask', 'id,displayName,formattedAddress,location'));
});

test('without a key, or when Google refuses, there are no suggestions and the field stays plain text', function () {
    config(['services.google_maps.key' => null]);
    Http::fake();

    $this->actingAs($this->user)->getJson('/customer/venues?q=SMX+Conv&session=a')->assertOk()->assertJson(['suggestions' => []]);
    Http::assertNothingSent();

    config(['services.google_maps.key' => 'test-key']);
    Http::fake(['*' => Http::response(['error' => ['status' => 'RESOURCE_EXHAUSTED']], 429)]);

    $this->actingAs($this->user)->getJson('/customer/venues?q=Manila+Hotel&session=a')->assertOk()->assertJson(['suggestions' => []]);
    $this->actingAs($this->user)->getJson('/customer/venues/'.VN_PLACE_ID.'?session=a')->assertNotFound();
});

test('the form says whether venue suggestions are on', function () {
    $this->actingAs($this->user)
        ->get(route('customer.new-request'))
        ->assertInertia(fn (Assert $page) => $page->where('venueSearch', true));

    config(['services.google_maps.key' => null]);

    $this->actingAs($this->user)
        ->get(route('customer.new-request'))
        ->assertInertia(fn (Assert $page) => $page->where('venueSearch', false));
});

test('only customers can search venues, and a search needs 3 letters', function () {
    $this->getJson('/customer/venues?q=SMX&session=a')->assertUnauthorized();
    $this->actingAs($this->user)->getJson('/customer/venues?q=SM&session=a')->assertUnprocessable();
});

test('the request keeps the venue\'s map location when one was picked, and none when typed', function () {
    $type = EventType::query()->where('status', 'active')->value('event_type_id');
    $base = [
        'requestType' => 'standard',
        'eventTypeId' => $type,
        'eventDate' => RequestDates::earliest(ServiceRequest::TYPE_STANDARD)->addDays(40)->toDateString(),
        'eventStartTime' => '14:00',
        'eventEndTime' => '22:00',
        'guests' => 100,
        'budget' => '₱250,000 – ₱500,000',
    ];
    // Skip a holiday if the date lands on one.
    while (Holidays::isHoliday($base['eventDate'])) {
        $base['eventDate'] = Carbon::parse($base['eventDate'])->addDay()->toDateString();
    }

    $this->actingAs($this->user)->post(route('customer.new-request.store'), [
        ...$base,
        'venue' => 'SMX Convention Center Manila, Seashell Ln, Pasay',
        'venuePlaceId' => VN_PLACE_ID,
        'venueLatitude' => '14.5352',
        'venueLongitude' => '120.9831',
    ])->assertSessionHasNoErrors();

    $picked = ServiceRequest::query()->latest('service_request_id')->first();
    expect($picked->venue_place_id)->toBe(VN_PLACE_ID)
        ->and((float) $picked->venue_latitude)->toBe(14.5352)
        ->and((float) $picked->venue_longitude)->toBe(120.9831);

    $this->actingAs($this->user)->post(route('customer.new-request.store'), [
        ...$base,
        'venue' => 'Our family home, 12 Mabini St., Marikina',
        'venuePlaceId' => '',
        'venueLatitude' => '',
        'venueLongitude' => '',
    ])->assertSessionHasNoErrors();

    $typed = ServiceRequest::query()->latest('service_request_id')->first();
    expect($typed->venue_place_id)->toBeNull()->and($typed->venue_latitude)->toBeNull();
});

test('coordinates must come in pairs and be real', function () {
    $this->actingAs($this->user)->post(route('customer.new-request.store'), [
        'requestType' => 'standard',
        'venue' => 'Somewhere',
        'venueLatitude' => '95',
    ])->assertSessionHasErrors(['venueLatitude', 'venueLongitude']);
});

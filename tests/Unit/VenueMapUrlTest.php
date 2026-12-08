<?php

use App\Models\ServiceRequest;

test('a venue picked from the suggestions opens its exact place on Google Maps', function () {
    $request = new ServiceRequest([
        'venue' => 'Grand Palace Events Hall, Quezon City',
        'venue_place_id' => 'ChIJgrand',
        'venue_latitude' => 14.6507,
        'venue_longitude' => 121.0494,
    ]);

    expect($request->venueMapUrl())
        ->toBe('https://www.google.com/maps/search/?api=1&query=14.6507000%2C121.0494000&query_place_id=ChIJgrand');
});

test('a venue typed by hand opens a Google Maps search for it', function () {
    $request = new ServiceRequest(['venue' => 'Private residence, Antipolo City']);

    expect($request->venueMapUrl())
        ->toBe('https://www.google.com/maps/search/?api=1&query=Private%20residence%2C%20Antipolo%20City');
});

test('there is no map link without a venue', function () {
    expect((new ServiceRequest(['venue' => '  ']))->venueMapUrl())->toBeNull();
});

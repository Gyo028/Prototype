<?php

return [
    /*
     * How many events the business takes on one day. A day with this many approved events
     * can't be picked for a new request, or when an event is moved.
     */
    'events_per_day' => (int) env('EVENTS_PER_DAY', 3),

    /*
     * Regular holidays proclaimed each year, on top of the ones App\Services\Holidays works
     * out by itself (fixed dates, National Heroes Day, Maundy Thursday and Good Friday).
     * Eid'l Fitr and Eid'l Adha follow the Islamic calendar, so their dates are declared by
     * a separate proclamation every year: add each one here once it is out.
     */
    'proclaimed_holidays' => [
        '2026-03-20' => "Eid'l Fitr",
        '2026-05-27' => "Eid'l Adha", // Proclamation No. 1264, s. 2026
    ],

    /* How far ahead a customer can request an event, in years. */
    'max_years_ahead' => 1,
];

<?php

return [
    /*
     * How many events the business takes on one day. A day with this many other events
     * can't be picked when an event is moved. To be confirmed with the client.
     */
    'events_per_day' => (int) env('EVENTS_PER_DAY', 3),
];

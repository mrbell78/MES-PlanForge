<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Factory timezone
    |--------------------------------------------------------------------------
    |
    | Shift patterns are declared in wall-clock time ("Monday, 06:00, eight
    | hours"). Turning that into the instants R5 needs requires a timezone,
    | because the UTC offset of "06:00" changes across a daylight-saving
    | boundary. This is that timezone.
    |
    | Distinct from config('app.timezone'), which stays UTC: every timestamp in
    | the database is timestamptz and is handled in UTC. This setting is used
    | only when interpreting a wall-clock shift declaration, never for storage.
    |
    | One factory is assumed. See docs/adr/0002-factory-timezone.md.
    |
    */

    'factory_timezone' => env('PLANFORGE_FACTORY_TIMEZONE', 'Europe/Berlin'),

];

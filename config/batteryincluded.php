<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Search driver
    |--------------------------------------------------------------------------
    |
    | "database" searches the elephpants table with LIKE, "batteryincluded"
    | asks the BatteryIncluded collection below and falls back to the
    | database whenever the service cannot be reached.
    |
    */

    'driver' => env('SEARCH_DRIVER', 'database'),

    /*
    |--------------------------------------------------------------------------
    | Collection
    |--------------------------------------------------------------------------
    |
    | The API key grants write access to the collection, so it must never
    | reach the browser.
    |
    */

    'base_url' => env('BATTERYINCLUDED_BASE_URL', 'https://api.batteryincluded.io/api/v1/collections/'),

    'collection' => env('BATTERYINCLUDED_COLLECTION', ''),

    'api_key' => env('BATTERYINCLUDED_API_KEY', ''),

    'locale' => env('BATTERYINCLUDED_LOCALE', 'en'),

    /*
    |--------------------------------------------------------------------------
    | Timeouts
    |--------------------------------------------------------------------------
    |
    | Seconds. The search runs while the visitor types, so reads give up
    | early and the database answers instead.
    |
    */

    'read_timeout' => (float) env('BATTERYINCLUDED_READ_TIMEOUT', 2.0),

    'connect_timeout' => (float) env('BATTERYINCLUDED_CONNECT_TIMEOUT', 1.0),

];

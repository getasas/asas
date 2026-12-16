<?php

declare(strict_types=1);

/**
 * Bootstrap endpoint configuration.
 *
 * Controls minimum supported app versions, maintenance mode,
 * and server-driven client behavior.
 */
return [

    /*
    |--------------------------------------------------------------------------
    | Minimum Supported App Versions (per platform)
    |--------------------------------------------------------------------------
    | Clients below these versions will receive a force_update directive.
    */
    'min_version' => [
        'ios'     => env('MIN_APP_VERSION_IOS', '1.0.0'),
        'android' => env('MIN_APP_VERSION_ANDROID', '1.0.0'),
        'web'     => env('MIN_APP_VERSION_WEB', '1.0.0'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Maintenance Mode
    |--------------------------------------------------------------------------
    | When enabled, the bootstrap endpoint returns maintenance info.
    | Platforms array can restrict maintenance to specific platforms.
    */
    'maintenance' => [
        'enabled'   => env('APP_MAINTENANCE', false),
        'message'   => env('APP_MAINTENANCE_MESSAGE', 'Service temporarily unavailable'),
        'platforms' => [], // Empty = all platforms. Or: ['ios', 'android']
    ],

];

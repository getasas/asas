<?php

declare(strict_types=1);

/**
 * Geographic system configuration.
 *
 * Controls default location, header keys for client-provided geo data,
 * IP cache TTL, and location hierarchy depth.
 *
 * The defaults follow the project's country and currency (config/project.php; read directly, because
 * config files load in name order and geo comes before project). The env keys still override them.
 */
$project = require __DIR__.'/project.php';

return [

    'default_country'  => env('GEO_DEFAULT_COUNTRY', strtoupper($project['country'])),
    'default_currency' => env('GEO_DEFAULT_CURRENCY', $project['currency']),

    /*
    |--------------------------------------------------------------------------
    | Request Header Keys
    |--------------------------------------------------------------------------
    | Header names the client uses to explicitly provide geo information.
    */
    'header_keys' => [
        'country'  => 'X-Country',
        'city'     => 'X-City',
        'currency' => 'X-Currency',
    ],

    /*
    |--------------------------------------------------------------------------
    | IP Geolocation Cache TTL (minutes)
    |--------------------------------------------------------------------------
    */
    'ip_cache_ttl' => 360,

    /*
    |--------------------------------------------------------------------------
    | Location Hierarchy
    |--------------------------------------------------------------------------
    | Define the depth of your location tree. Simple projects use ['country', 'city'].
    | Complex projects may use the full hierarchy.
    */
    'hierarchy' => ['country', 'city'],

];

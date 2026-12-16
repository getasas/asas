<?php

declare(strict_types=1);

/**
 * Observability configuration for performance monitoring and logging.
 */
return [

    /*
    |--------------------------------------------------------------------------
    | Slow Request Threshold (milliseconds)
    |--------------------------------------------------------------------------
    | Requests exceeding this duration will be logged as warnings.
    */
    'slow_request_threshold' => env('SLOW_REQUEST_THRESHOLD_MS', 2000),

];

<?php

declare(strict_types=1);

/**
 * Resilience configuration for idempotency.
 */
return [

    /*
    |--------------------------------------------------------------------------
    | Idempotency Key TTL (seconds)
    |--------------------------------------------------------------------------
    | How long to store idempotency responses. Default: 24 hours.
    */
    'idempotency_ttl' => (int) env('IDEMPOTENCY_TTL', 86400),

    /*
    |--------------------------------------------------------------------------
    | Idempotency Lock (seconds)
    |--------------------------------------------------------------------------
    | How long a request holds the lock while it runs. A repeat with the same
    | key during this time gets HTTP 409.
    */
    'idempotency_lock_seconds' => (int) env('IDEMPOTENCY_LOCK_SECONDS', 30),

];

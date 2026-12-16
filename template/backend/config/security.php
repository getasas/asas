<?php

declare(strict_types=1);

return [

    /* Headers on every /api response (App\Http\Middleware\SecurityHeaders). */
    'headers' => [
        'referrer_policy' => env('SECURITY_REFERRER_POLICY', 'no-referrer'),

        /*
         * Strict-Transport-Security max-age in seconds, sent only over https. 0 is off (the default): a host
         * that ever answers on plain http becomes unreachable for that long. Behind a proxy, set the trusted
         * proxies so the https scheme is seen.
         */
        'hsts_max_age' => (int) env('SECURITY_HSTS_MAX_AGE', 0),
    ],

    /*
     * What one request may carry, checked before anything walks the payload (App\Http\Middleware\LimitRequestShape).
     * Body size: 413, not applied to multipart uploads (the upload rules, post_max_size and the web server bound
     * those). Depth, list length and value count: 422, applied to every request.
     */
    'limits' => [
        'max_body_kb' => (int) env('INPUT_MAX_BODY_KB', 2048),
        'max_depth'   => (int) env('INPUT_MAX_DEPTH', 8),
        'max_items'   => (int) env('INPUT_MAX_ITEMS', 1000),
        'max_fields'  => (int) env('INPUT_MAX_FIELDS', 5000),
    ],
];

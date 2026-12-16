<?php

declare(strict_types=1);

return [

    /*
     * The `api` limiter, attached to the whole `api` middleware group (bootstrap/app.php), so every API
     * route of the shell and of every module is limited. Counted per logged-in user, per IP for guests.
     * Over the limit: 429 in the standard envelope, with Retry-After and X-RateLimit-* headers.
     * Routes named `webhooks.*` are not counted here (a gateway calls from a few IPs); each keeps its own limit.
     * Stricter limits on single routes (sign-in, codes, uploads) are added on those routes.
     */
    'rate_limit' => [
        'per_minute' => (int) env('API_RATE_LIMIT', 120),
    ],
];

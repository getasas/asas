<?php

declare(strict_types=1);

return [
    /* Seconds a non-money metric is cached (0 = never). Money metrics are never cached. */
    'cache_ttl' => (int) env('STATS_CACHE_TTL', 60),

    /* The longest range one request may ask for, in days. */
    'max_days' => (int) env('STATS_MAX_DAYS', 366),

    /* The wall clock of "from" and "to" and of the day and month buckets. Times are stored in UTC. */
    'timezone' => env('STATS_TIMEZONE', 'Asia/Riyadh'),

    /* The range when the request names none: this many days ending today. */
    'default_days' => 30,
];

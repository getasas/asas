<?php

declare(strict_types=1);

return [
    /* Days an exported file is kept: 1 | 7 | 30. It holds personal data. */
    'keep_days' => env('EXPORTS_KEEP_DAYS', '7'),

    /* Minutes a download link works, 1 to 60. The link needs no login, so keep it short. */
    'link_minutes' => (int) env('EXPORTS_LINK_MINUTES', 15),

    /* Largest export in rows. A bigger one is refused when it is asked for, never cut short. */
    'max_rows' => (int) env('EXPORTS_MAX_ROWS', 10000),

    /* Seconds the job may run. Keep it below the queue connection's retry_after (90 by default). */
    'timeout' => (int) env('EXPORTS_TIMEOUT', 80),

    'queue' => env('EXPORTS_QUEUE', 'default'),

    /* A private disk. */
    'disk' => env('EXPORTS_DISK', 'local'),

    /* Timezone of the dates written in the files. */
    'timezone' => env('EXPORTS_TIMEZONE', 'Asia/Riyadh'),
];

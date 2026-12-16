<?php

declare(strict_types=1);

return [
    /* devices:prune deletes devices not registered or refreshed for this many days (stale push tokens). */
    'prune_after_days' => (int) env('DEVICES_PRUNE_AFTER_DAYS', 90),
];

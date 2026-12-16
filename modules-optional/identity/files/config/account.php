<?php

declare(strict_types=1);

return [
    /* users:purge-deleted hard-deletes accounts that were soft-deleted more than this many days ago. */
    'purge_after_days' => (int) env('ACCOUNT_PURGE_AFTER_DAYS', 30),
];

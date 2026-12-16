<?php

declare(strict_types=1);

return [
    /* Options (module.json): REPORTS_AUTO_HIDE_AFTER off|3|5|10, REPORTS_LIMIT_PER_DAY 10|20|50. */
    'auto_hide_after' => env('REPORTS_AUTO_HIDE_AFTER', 'off'),
    'limit_per_day'   => (int) env('REPORTS_LIMIT_PER_DAY', 20),

    /* Reasons a project adds to the built-in ones: code => ['en' => '...', 'ar' => '...']. Code: lowercase letters, digits, _ (up to 40). */
    'extra_reasons' => [],

    /* The longest note a reporter may write, the page sizes of the lists. */
    /* New blocks one person may make a day (lifting a block does not give it back). A fixed limit, not an install option. */
    'blocks_per_day' => 30,

    'note_max'     => 1000,
    'per_page'     => 20,
    'max_per_page' => 50,
];

<?php

declare(strict_types=1);

return [
    /* single (default): one overall star rating. multi: one rating per active criterion the admin manages; the overall is their average. */
    'criteria' => env('REVIEWS_CRITERIA', 'single'),

    /* publish (default): a review is visible at once. pending: hidden until an admin approves it (a changed comment goes back to pending). */
    'moderation' => env('REVIEWS_MODERATION', 'publish'),

    /* Days after the source was completed in which it can be reviewed: 7, 14, 30, 90 or none. */
    'window_days' => env('REVIEWS_WINDOW_DAYS', '30'),

    /* Hours after creation in which the author can edit: 24, 48, 168 or off. */
    'edit_hours' => env('REVIEWS_EDIT_HOURS', '48'),

    /* on (default): the customer is asked for a review when a booking is completed (bookings link, needs notifications). */
    'ask_after_booking' => env('REVIEWS_ASK_AFTER_BOOKING', 'on'),

    /*
     | Reviewed types (morph aliases) that may be reviewed without a source, one review per author. Empty by default:
     | a review needs a completed source (a registered ReviewSource, for example the bookings link). A project that
     | reviews products adds 'product' here (the alias must be in the morph map).
     */
    'direct_types' => [],

    'comment_max' => 2000,
    'reply_max'   => 1000,

    'per_page'     => 20,
    'max_per_page' => 50,
];

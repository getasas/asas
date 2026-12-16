<?php

declare(strict_types=1);

return [
    /* Days after a ticket is closed in which the user's reply reopens it: 7, 30 or always. Later the user opens a new ticket. */
    'reopen_days' => env('SUPPORT_TICKETS_REOPEN_DAYS', '7'),

    /* Days without a reply from the user after which an answered ticket closes by itself: 0 (never), 3, 7 or 14. */
    'auto_close_days' => (int) env('SUPPORT_TICKETS_AUTO_CLOSE_DAYS', 7),

    /* Constants (not install options). */
    'open_limit'            => 10,    // tickets one person may have not closed at the same time
    'rate_limit_per_minute' => 10,    // tickets and replies one person may send per minute
    'max_attachments'       => 5,     // files on one message
    'max_length'            => 5000,  // characters in one message
    'page_size'             => 20,    // tickets per page, the cap is 100
];

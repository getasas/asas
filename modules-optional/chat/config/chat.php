<?php

declare(strict_types=1);

return [
    /*
     | What a new-message notification says (needs the notifications module; without it nothing is sent):
     | private : "New message on <record label>", never the text (default).
     | preview : the first 80 characters of the text.
     | off     : no notification.
     */
    'notify' => env('CHAT_NOTIFY', 'private'),

    /* Minutes after sending in which the sender may edit or delete a message. 0 = messages can be neither edited nor deleted. */
    'edit_window_minutes' => (int) env('CHAT_EDIT_WINDOW_MINUTES', 15),

    /* Hours after the record reaches a final state when the thread becomes read-only. 0 = it never closes. Computed live, never by a job. */
    'close_after_hours' => (int) env('CHAT_CLOSE_AFTER_HOURS', 72),

    /* on | off: may a message carry attachments (through the Media module)? */
    'attachments' => env('CHAT_ATTACHMENTS', 'on'),

    /* Messages one user may send per minute (429 with Retry-After after that). */
    'rate_limit_per_minute' => (int) env('CHAT_RATE_LIMIT_PER_MINUTE', 30),

    /* Constants (not install options). */
    'max_length'           => 2000,  // characters in one message
    'max_attachments'      => 5,
    'page_size'            => 50,    // messages per poll, also the cap
    'notify_every_minutes' => 30,    // at most one notification per thread per person until they mark it read, or this long
];

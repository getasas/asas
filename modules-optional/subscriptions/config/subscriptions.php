<?php

declare(strict_types=1);

return [
    /*
     | Who subscribes. users: a customer account. providers: a provider (needs the providers module; the owner
     | pays). both: either. auto (default): providers when the providers module is installed, else users.
     */
    'subscribers' => env('SUBSCRIPTIONS_SUBSCRIBERS', 'auto'),

    /*
     | manual (default): each period is a new payment the subscriber makes (a reminder is sent before the end).
     | auto: the saved card is charged at each renewal. Needs payments with PAYMENTS_SAVED_CARDS=on (the app refuses to
     | boot without it) and the customer's consent when subscribing. Legal weight: acknowledged in the plan file.
     */
    'renewal' => env('SUBSCRIPTIONS_RENEWAL', 'manual'),

    /* Days a subscriber keeps the plan after a period ended unpaid (past_due), before it expires. */
    'grace_days' => (int) env('SUBSCRIPTIONS_GRACE_DAYS', 7),

    /* After a failed automatic charge: retry this many days after the failure, one number per retry (comma separated). */
    'retry_days' => env('SUBSCRIPTIONS_RETRY_DAYS', '1,3,5'),

    /* once: one trial per subscriber. per-plan: one trial per subscriber and plan. off: no trial, whatever the plan says. */
    'trial' => env('SUBSCRIPTIONS_TRIAL', 'once'),

    /* Reminders before a period ends (manual renewal): days, comma separated, each sent once per period. */
    'reminder_days' => env('SUBSCRIPTIONS_REMINDER_DAYS', '7,1'),

    /* A first payment that was not completed holds nothing: the pending subscription expires after this many minutes. */
    'pending_minutes' => 60,

    'per_page'     => 20,
    'max_per_page' => 100,
];

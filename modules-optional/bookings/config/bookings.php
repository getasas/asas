<?php

declare(strict_types=1);

return [
    /*
     | none      : no payment concept (free appointments, consultations paid elsewhere).
     | at-venue  : (default) the price is shown and paid at the venue; nothing is charged in the app.
     | online    : a payment is created at booking and the slot is held until it is authorized or paid.
     |             Needs the payments module (the app refuses to boot without it). Works with payments in
     |             capture=manual (authorize now, capture on accept, void on reject) and capture=auto (paid now,
     |             refunded on reject or cancel).
     | A booking keeps the mode it was made with: changing the option never touches live bookings.
     */
    'payment' => env('BOOKINGS_PAYMENT', 'at-venue'),

    /* manual (default): the provider accepts or rejects. auto: a requested booking is accepted at once (both events fire). */
    'accept' => env('BOOKINGS_ACCEPT', 'manual'),

    /*
     | Online: a payment that succeeds after the hold ran out and the system cancelled the booking (a gateway that did not
     | answer can settle up to payments.in_doubt_fail_after_minutes later).
     | restore : (default) the booking comes back when it can still take place (slot free, start in the future, provider
     |           active, the customer did not book again with this provider); otherwise the money is refunded.
     | refund  : the money is always refunded (voided when only authorized).
     */
    'late_payment' => env('BOOKINGS_LATE_PAYMENT', 'restore'),

    /* Start times are offered every this many minutes from the opening time of each interval. */
    'slot_step' => (int) env('BOOKINGS_SLOT_STEP', 30),

    /* The customer cancels freely until this many hours before the start (and always before the provider accepts). */
    'cancel_free_hours' => (int) env('BOOKINGS_CANCEL_FREE_HOURS', 24),

    /* The provider may press Start from this many minutes before the start time (a customer who arrives early). Complete is never allowed before the start time. */
    'start_early_minutes' => (int) env('BOOKINGS_START_EARLY_MINUTES', 30),

    /* The customer is reminded this many hours before the start (a notification, when notifications is installed). 0 = off. */
    'reminder_hours' => (int) env('BOOKINGS_REMINDER_HOURS', 24),

    /* Wall clock of working hours and slot grids. Stored times are UTC. */
    'timezone' => env('BOOKINGS_TIMEZONE', 'Asia/Riyadh'),

    'buffer_minutes'   => 0,   // empty time kept after every booking
    'lead_hours'       => 1,   // earliest start: now plus this
    'max_days_ahead'   => 60,  // latest start: today plus this
    'hold_minutes'     => 15,  // online: how long an unpaid booking holds its slot
    'default_capacity' => 1,   // bookings a provider serves at the same time (a provider's own setting overrides)
    'max_services'     => 10,  // services in one booking

    /* Online with payments split on: the platform's commission, in percent of the price before VAT (the VAT on it is added by BookingFlow and comes out of the provider's share).
       A commission module replaces BookingCommission; this default is 0 (the provider gets everything). */
    'commission_percent' => (string) env('BOOKINGS_COMMISSION_PERCENT', '0'),

    'per_page'     => 20,
    'max_per_page' => 100,
];

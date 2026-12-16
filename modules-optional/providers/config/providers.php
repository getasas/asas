<?php

declare(strict_types=1);

$on = fn (string $key): bool => in_array(strtolower((string) env($key, 'off')), ['on', 'true', '1'], true);

return [
    /*
     | owner-only (default): every provider has one member, its owner.
     | team: the owner invites managers and staff by phone or email.
     | The provider_members table exists either way, so switching later needs no data migration.
     */
    'members' => env('PROVIDERS_MEMBERS', 'owner-only'),

    /*
     | on: a provider whose debt (`provider_owes`) is partly older than debt_block_after_days cannot take new work
     | (abilities in `new_work_abilities`); the block lifts when nothing open is that old (lead, 2026-12-13).
     */
    'block_on_debt'         => $on('PROVIDERS_BLOCK_ON_DEBT'),
    'debt_block_after_days' => 30,

    /* Super admins pass every check but are not notified of admin inboxes unless this is on. */
    'notify_super_admins' => $on('PROVIDERS_NOTIFY_SUPER_ADMINS'),

    'invite_ttl_days'        => 7,
    'debt_alert_after_days'  => 30,   // a debt unpaid this long notifies the holders of admin.providers.debts
    'debt_alert_repeat_days' => 7,    // and again after this many days while it stays open

    /*
     | What each role may do. An ability is a string a route names in `provider.can:<ability>`; `*` matches any
     | text. A project may edit this map; other modules add their abilities here (`work.*` is the day-to-day work
     | of the provider: its orders or bookings, schedule, customer messages).
     |
     |  owner   everything.
     |  manager everything except members, payout and bank details, and closing the provider.
     |  staff   day-to-day work only: no earnings, payouts, bank details, members, profile or settings.
     */
    'abilities' => [
        'owner'   => ['*'],
        'manager' => ['work.*', 'profile.view', 'profile.edit', 'earnings.view', 'members.view'],
        'staff'   => ['work.*'],
    ],

    /* Abilities that take new work (see block_on_debt). Other modules route their "accept a new job" actions here. */
    'new_work_abilities' => ['work.new'],

    /*
     | A provider that is not active may still use these abilities (by its status). Everything else answers 403.
     | A pending provider (the application waits for approval) can complete its profile; a suspended one can look.
     */
    'inactive_abilities' => [
        'pending'   => ['profile.view', 'profile.edit', 'application.resubmit'],
        'suspended' => ['profile.view', 'members.view'],
        'closed'    => ['profile.view'],
    ],

    /*
     | Profile fields a provider may edit, and which of them change only through admin approval (the others apply
     | at once). Default: identity-like fields wait for approval; contact details and descriptions are free.
     | Bank and payout details ALWAYS wait for approval and only the owner may submit them: not configurable.
     */
    'profile_fields' => [
        'name_ar', 'name_en', 'description_ar', 'description_en', 'contact_phone', 'contact_email',
        'logo', 'commercial_registration', 'tax_number',
    ],
    'approval_fields' => ['name_ar', 'name_en', 'logo', 'commercial_registration', 'tax_number'],

    'per_page'     => 20,
    'max_per_page' => 100,
];

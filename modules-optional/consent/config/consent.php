<?php

declare(strict_types=1);

return [
    // client | client-provider | off: which signed-in routes answer 403 until the user has accepted.
    'guard' => env('CONSENT_GUARD', 'client'),

    // required | off: whether register needs the current versions accepted.
    'signup' => env('CONSENT_SIGNUP', 'required'),

    // clear | keep: IP and user agent of the acceptances when the account is deleted.
    'on_delete' => env('CONSENT_ON_DELETE', 'clear'),

    // 1 | 2 | 5 | 10 | forever: years the records of a deleted account are kept. An existing account's are always kept.
    'retention_years' => env('CONSENT_RETENTION_YEARS', '5'),

    // Route names (wildcards allowed) a user who has not accepted can still call: accept, sign out, read the profile, leave.
    'open_routes' => [
        'client.consent.*',
        'client.auth.*',
        'client.profile.view',
        'client.profile.delete',
    ],

    'per_page'     => 20,
    'max_per_page' => 100,
];

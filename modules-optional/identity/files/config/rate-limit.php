<?php

declare(strict_types=1);

return [
    /* Attempts per minute. 0 turns the limit off. */
    'login_per_minute' => env('IDENTITY_LOGIN_LIMIT', 'on') === 'off' ? 0 : (int) env('RATE_LIMIT_LOGIN_PER_MINUTE', 5),
    'auth_per_minute'  => (int) env('RATE_LIMIT_AUTH_PER_MINUTE', 10),

    /* Route names. `login` counts per email or phone plus IP, `auth` per IP. */
    'routes' => [
        'login' => ['client.auth.login', 'client.auth.login-code.verify', 'admin.auth.login', 'admin.auth.login-code.verify'],
        'auth'  => [
            'client.auth.login-code',
            'admin.auth.login-code',
            'client.auth.register',
            'client.auth.verify',
            'client.auth.resend',
            'client.auth.forgot',
            'client.auth.reset',
            'client.profile.contact',
            'client.profile.contact.confirm',
        ],
    ],
];

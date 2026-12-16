<?php

declare(strict_types=1);

/** A comma separated .env value as a list: a project has one client id per platform (iOS, Android, web). */
$list = static fn (?string $value): array => array_values(array_filter(array_map('trim', explode(',', (string) $value))));

return [
    /* google | apple | both. A provider with no client id is off, whatever this says. */
    'providers' => env('SOCIAL_LOGIN_PROVIDERS', 'both'),

    /* refuse | link: a new provider account whose verified email is already used by a user. */
    'email_match' => env('SOCIAL_LOGIN_EMAIL_MATCH', 'refuse'),

    /* required | optional: does a Google token have to carry a nonce from this server? Apple always does. */
    'google_nonce' => env('SOCIAL_LOGIN_GOOGLE_NONCE', 'required'),

    'google' => [
        'client_ids' => $list(env('GOOGLE_CLIENT_IDS')),
        'issuers'    => ['https://accounts.google.com', 'accounts.google.com'],
        'jwks_url'   => 'https://www.googleapis.com/oauth2/v3/certs',
    ],

    'apple' => [
        'client_ids' => $list(env('APPLE_CLIENT_IDS')),
        'issuers'    => ['https://appleid.apple.com'],
        'jwks_url'   => 'https://appleid.apple.com/auth/keys',

        /* Token revocation (App Store Review Guideline 5.1.1(v)). Off until all three are set. */
        'team_id'     => env('APPLE_TEAM_ID'),
        'key_id'      => env('APPLE_KEY_ID'),
        'private_key' => env('APPLE_PRIVATE_KEY'),
        'token_url'   => 'https://appleid.apple.com/auth/token',
        'revoke_url'  => 'https://appleid.apple.com/auth/revoke',
    ],

    /* Seconds a nonce can be used. */
    'nonce_ttl' => (int) env('SOCIAL_LOGIN_NONCE_TTL_SECONDS', 600),

    /* Seconds a provider's signing keys are cached; an unknown key id refetches them sooner. */
    'jwks_cache_seconds' => 3600,

    /* Seconds of clock difference accepted on exp, iat and nbf. */
    'leeway' => 60,
];

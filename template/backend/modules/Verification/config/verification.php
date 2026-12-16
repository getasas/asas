<?php

return [
    /* Digits in a code. Below 6 is raised to 6. */
    'code_length'        => (int) env('VERIFICATION_CODE_LENGTH', 6),
    'expires_in_minutes' => (int) env('VERIFICATION_EXPIRES_MINUTES', 10),

    /* Wrong tries a code allows; the last one kills it (a new code is needed). */
    'max_attempts'    => (int) env('VERIFICATION_MAX_ATTEMPTS', 3),
    'supported_types' => ['email', 'phone'],
    'load_routes'     => false,

    /*
     * How often codes are sent (send and resend together). 0 turns one cap off.
     * Per address (email or phone): a short window and a day. Per IP: an hour.
     */
    'limits' => [
        'per_target_10_minutes' => (int) env('VERIFICATION_SENDS_PER_10_MINUTES', 3),
        'per_target_day'        => (int) env('VERIFICATION_SENDS_PER_DAY', 10),
        'per_ip_hour'           => (int) env('VERIFICATION_SENDS_PER_IP_HOUR', 20),
    ],

    /*
     * Phones are kept as international digits without the plus (<country code><national number>, for example
     * 9665XXXXXXXX). `countries` lists the accepted country codes, comma separated in the env: Saudi Arabia only by
     * default (option identity.phone-countries). The first one is the country of a number written with no country code.
     * `rules` is the pattern of a national mobile number (without the trunk 0) of each country the kit has a rule for;
     * a code with no rule is never accepted. Written from the public numbering plans, not checked by a regulator:
     * check a country before launch there.
     */
    'phone' => [
        'countries' => array_values(array_filter(array_map('trim', explode(',', (string) env('VERIFICATION_PHONE_COUNTRIES', '966'))))),
        'rules'     => [
            '966' => '/^5\d{8}$/',            # Saudi Arabia: 5X XXX XXXX
            '971' => '/^5[024568]\d{7}$/',    # United Arab Emirates: 50, 52, 54, 55, 56, 58
            '965' => '/^[569]\d{7}$/',        # Kuwait: 8 digits starting 5, 6 or 9
            '973' => '/^[36]\d{7}$/',         # Bahrain: 8 digits starting 3 or 6
            '974' => '/^[3567]\d{7}$/',       # Qatar: 8 digits starting 3, 5, 6 or 7
            '968' => '/^[79]\d{7}$/',         # Oman: 8 digits starting 7 or 9
            '20'  => '/^1[0125]\d{8}$/',      # Egypt: 10, 11, 12 or 15 then 8 digits
            '962' => '/^7[789]\d{7}$/',       # Jordan: 77, 78 or 79 then 7 digits
        ],
    ],

    /* Dev/testing shortcut: when set (for example 111111) every code is this value. Ignored in production. */
    'fixed_code' => env('VERIFICATION_FIXED_CODE'),
];

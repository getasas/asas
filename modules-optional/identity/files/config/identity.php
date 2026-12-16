<?php

declare(strict_types=1);

return [
    /* Which login values the app accepts: email, phone or both. */
    'login_field' => env('IDENTITY_LOGIN_FIELD', 'both'),

    /* open: anyone can register. Any other value counts as closed. */
    'registration' => env('IDENTITY_REGISTRATION', 'open'),

    /* on: a confirmed code alone signs an existing account in. Any other value counts as off. */
    'code_signin' => env('IDENTITY_CODE_SIGNIN', 'off'),

    /*
     | password: sign-up asks for a password (today's behaviour). code: sign-up and sign-in use a one-time code and no
     | password. Any other value counts as password. Either way a code sign-in route pair exists when this is `code`.
     */
    'signup' => env('IDENTITY_SIGNUP', 'password'),

    /*
     | How the admin panel signs in. password: email or phone and a password (today's behaviour). code: a one-time code
     | and no password (the password route does not exist). both: either. Any other value counts as password.
     */
    'admin_login' => env('IDENTITY_ADMIN_LOGIN', 'password'),

    /*
     | Extra user types besides admins and clients: none, or a list such as driver:self,courier:admin,manager:staff
     | (see App\Support\Auth\UserTypes). Each gets its own sign-in and is refused everywhere else.
     */
    'user_types' => env('IDENTITY_USER_TYPES', 'none'),

    /* Routes (by name, `*` matches any ending) every extra app type may use besides its own `<type>.*` ones. */
    'shared_type_routes' => ['client.upload', 'client.consent.*', 'client.notifications.*', 'shared.notifications.*'],

    /* More routes for one extra type, for example ['driver' => ['client.addresses.*']]. */
    'type_routes' => [],
];

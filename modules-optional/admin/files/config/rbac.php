<?php

return [
    /*
     | Route names that need no permission once the user is authenticated
     | (own profile, etc.). Everything else under the `rbac.auto` middleware is
     | denied unless the user's role or the user holds a permission whose
     | `route_name` equals the route name. Super admins pass everything.
     | `*` matches any suffix.
     */
    'exempt' => [
        'admin.profile.*',
        'admin.auth.logout',
    ],

    /* Value of users.user_type that bypasses every check. */
    'super_admin' => 'super_admin',

    /*
     | Values of users.user_type that may use admin routes at all, exempt ones included. Any other account
     | (a client token, for one) is refused before permissions are looked at; an empty list refuses everyone.
     | Extra staff types chosen at install (IDENTITY_USER_TYPES, `name:staff`) are added by identity at boot;
     | an admin-side type a project adds by hand is listed here.
     */
    'admin_types' => ['super_admin', 'supervisor'],
];

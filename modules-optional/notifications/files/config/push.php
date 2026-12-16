<?php

declare(strict_types=1);

return [
    /*
     * Push delivery: none | fcm. `none` (default) sends nothing and loads nothing: the database inbox is all there is.
     * `fcm` sends to every device of the user (module devices) through Firebase Cloud Messaging HTTP v1.
     * `fake` records messages for tests: app(PushManager::class)->fake().
     */
    'driver' => env('NOTIFICATIONS_PUSH', 'none'),

    'fcm' => [
        /* Path to the Firebase service-account JSON file (kept outside git). Credentials come from env only. */
        'credentials_path' => env('FCM_CREDENTIALS_PATH'),
        /* Overrides the project_id inside the JSON file. */
        'project_id'       => env('FCM_PROJECT_ID'),
        'timeout'          => (int) env('FCM_TIMEOUT', 10),
    ],
];

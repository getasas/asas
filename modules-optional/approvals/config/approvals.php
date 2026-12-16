<?php

declare(strict_types=1);

return [
    /*
     | Admin inbox: when a request is submitted, the staff who hold the `admin.approvals.index` permission get a
     | notification (needs the notifications module; without it the pending list is the inbox).
     | Super admins pass every check but are not notified unless this is on, so one inbox does not reach all of them.
     */
    'notify_super_admins' => in_array(strtolower((string) env('APPROVALS_NOTIFY_SUPER_ADMINS', 'off')), ['on', 'true', '1'], true),

    'per_page'     => 20,
    'max_per_page' => 100,
];

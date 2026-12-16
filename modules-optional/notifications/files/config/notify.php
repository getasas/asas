<?php

return [
    # Queue used by notification jobs. A worker must listen to it (queue:work --queue=default,notifications).
    'queue' => env('NOTIFY_QUEUE', 'default'),
];

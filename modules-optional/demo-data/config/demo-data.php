<?php

declare(strict_types=1);

return [
    // on | off. On: `php artisan db:seed` (and migrate --seed) adds the demo data, only when APP_ENV=local.
    // Off: nothing is seeded; demo:reset still works by hand. Anything but on counts as off.
    'seed' => env('DEMO_DATA_SEED', 'on'),

    // Every demo account's email ends with this domain (.test is reserved: it never receives mail).
    'email_domain' => 'demo.test',

    // The project's own demo links (classes implementing Modules\DemoData\Contracts\DemoLink), run after the
    // module links in this order. Each marks every row it makes, so demo:purge removes it.
    'links' => [],
];

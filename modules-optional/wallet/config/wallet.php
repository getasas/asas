<?php

declare(strict_types=1);

return [
    /* The currency is the project's (config('project.currency'): PROJECT_CURRENCY, or the country's). */

    /* Page size of GET client/wallet/transactions: default and hard cap. */
    'per_page'     => 20,
    'max_per_page' => 100,
];

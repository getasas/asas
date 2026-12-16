<?php

declare(strict_types=1);

return [
    /* required (default): a new offer, or a changed price, period, limit or service list, waits for an admin in approvals. off: a provider's offer is live at once. */
    'approval' => env('OFFERS_APPROVAL', 'required'),

    /* The most one line can be reduced, in percent of its price before VAT: 50, 70 or 90. Applied when the offer is saved and again when a booking is priced (a free line would make a zero payment). */
    'max_discount_percent' => env('OFFERS_MAX_DISCOUNT_PERCENT', '70'),

    'per_page'     => 20,
    'max_per_page' => 50,
];

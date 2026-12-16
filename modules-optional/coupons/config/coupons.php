<?php

declare(strict_types=1);

return [

    // platform | provider: who pays for a coupon's discount. See README, "Who pays".
    'funded_by' => env('COUPONS_FUNDED_BY', 'platform'),

    // off | on: may a code be used on an order that already has another discount (an offer)?
    'stacking' => env('COUPONS_STACKING', 'off'),

    'per_page'     => 20,
    'max_per_page' => 50,
];

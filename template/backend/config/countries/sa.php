<?php

declare(strict_types=1);

/*
 * Data for one country, read through config('countries.<code>'). Only Saudi Arabia ships.
 * The seam for another country: add config/countries/<code>.php with the same keys; `asas new`
 * accepts a country only when its file exists. Values here are defaults; a project overrides them in .env.
 */
return [
    'name'       => 'Saudi Arabia',
    'currency'   => 'SAR',
    'vat_rate'   => '15',          // percent, a string so no float is ever used
    'phone_code' => '+966',
    'timezone'   => 'Asia/Riyadh',
];

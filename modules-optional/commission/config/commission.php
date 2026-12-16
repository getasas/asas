<?php

declare(strict_types=1);

return [
    /* weekly | monthly: the length of a statement period (Monday to Sunday, or the calendar month). */
    'period' => env('COMMISSION_PERIOD', 'monthly'),

    /* yearly: the counter restarts each year (COM-2026-000001). continuous: one running counter (COM-000001). */
    'numbering' => env('COMMISSION_NUMBERING', 'yearly'),

    /* The first part of every document number. */
    'prefix' => env('COMMISSION_PREFIX', 'COM'),

    /* Period boundaries and the year of a number are read in this timezone. */
    'timezone' => env('COMMISSION_TIMEZONE', 'Asia/Riyadh'),

    /* The seller on every document: the platform. Snapshotted onto each document when it is issued. */
    'seller' => [
        'name'                    => env('COMMISSION_SELLER_NAME', ''),
        'vat_number'              => env('COMMISSION_SELLER_VAT_NUMBER', ''),
        'commercial_registration' => env('COMMISSION_SELLER_CR', ''),
        'address'                 => env('COMMISSION_SELLER_ADDRESS', ''),
    ],

    /* A difference up to this many minor units between the gateway report and the ledger still counts as matched. */
    'reconcile_tolerance_minor' => 0,

    'per_page'     => 20,
    'max_per_page' => 100,
];

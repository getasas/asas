<?php

declare(strict_types=1);

/*
 * Project-wide facts set once at install.
 *
 * country : written by `asas new` (plan file `country` or --country, default sa). It names a file in
 *           config/countries/ (only sa ships); that country's data is config('countries.<country>').
 * currency: the one ISO 4217 currency of every money module. Read in this order: PROJECT_CURRENCY, then the
 *           older module keys WALLET_CURRENCY and PAYMENTS_CURRENCY (still honoured), then the country's
 *           currency. When two of those keys are set to different values the app refuses to boot
 *           (App\Support\ProjectCurrency), because money modules would disagree.
 * vat_rate: percent as a string (no float), from PROJECT_VAT_RATE or the country.
 */
$country = 'sa';

$countryFile = __DIR__.'/countries/'.$country.'.php';
$countryData = is_file($countryFile) ? require $countryFile : [];

$currencyKeys = array_filter([
    'PROJECT_CURRENCY'  => env('PROJECT_CURRENCY'),
    'WALLET_CURRENCY'   => env('WALLET_CURRENCY'),
    'PAYMENTS_CURRENCY' => env('PAYMENTS_CURRENCY'),
], fn ($value): bool => is_string($value) && trim($value) !== '');

return [
    'country' => $country,

    'currency' => strtoupper(trim((string) (reset($currencyKeys) ?: ($countryData['currency'] ?? 'SAR')))),

    /* The currency keys found in .env, kept so the boot check also works with a cached config. */
    'currency_keys' => array_map(fn ($value): string => strtoupper(trim((string) $value)), $currencyKeys),

    'vat_rate' => (string) env('PROJECT_VAT_RATE', $countryData['vat_rate'] ?? '0'),
];

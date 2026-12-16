<?php

declare(strict_types=1);

namespace App\Infrastructure\Geo\Resolvers;

use App\Contracts\Geo\GeoResolverInterface;
use App\Infrastructure\Geo\GeoContext;
use Illuminate\Http\Request;

/**
 * Resolves geo context from explicit request headers.
 *
 * Highest priority resolver — if the client sends X-Country (and optionally
 * X-City, X-Currency), those values are trusted directly. Used by mobile
 * apps that know the user's location from device GPS.
 *
 * @package App\Infrastructure\Geo\Resolvers
 */
class HeaderGeoResolver implements GeoResolverInterface
{
    /**
     * {@inheritdoc}
     */
    public function resolve(Request $request): mixed
    {
        $headerKeys = config('geo.header_keys', [
            'country'  => 'X-Country',
            'city'     => 'X-City',
            'currency' => 'X-Currency',
        ]);

        $country = $request->header($headerKeys['country']);

        # Header resolver only succeeds if country is explicitly provided
        if (! $country) {
            return null;
        }

        return new GeoContext(
            country: $country,
            city: $request->header($headerKeys['city']),
            currency: $request->header($headerKeys['currency']) ?? $this->currencyForCountry($country),
            timezone: null,
            latitude: null,
            longitude: null,
            source: 'header',
        );
    }

    private function currencyForCountry(string $country): string
    {
        # Basic mapping — full implementation via CurrencyService
        return match ($country) {
            'EG'    => 'EGP', 'SA' => 'SAR', 'AE' => 'AED',
            'KW'    => 'KWD', 'US' => 'USD',
            default => config('geo.default_currency', 'USD'),
        };
    }
}

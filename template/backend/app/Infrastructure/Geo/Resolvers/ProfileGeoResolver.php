<?php

declare(strict_types=1);

namespace App\Infrastructure\Geo\Resolvers;

use App\Contracts\Geo\GeoResolverInterface;
use App\Infrastructure\Geo\GeoContext;
use Illuminate\Http\Request;

/**
 * Resolves geo context from the authenticated user's profile.
 *
 * Second priority — uses the user's stored country/city if they're
 * authenticated and have location data on their profile.
 *
 * @package App\Infrastructure\Geo\Resolvers
 */
class ProfileGeoResolver implements GeoResolverInterface
{
    /**
     * {@inheritdoc}
     */
    public function resolve(Request $request): mixed
    {
        $user = $request->user();

        if (! $user) {
            return null;
        }

        # Check if user has country info on their profile
        $country = $user->country_code ?? $user->country ?? null;

        if (! $country) {
            return null;
        }

        return new GeoContext(
            country: $country,
            city: $user->city         ?? null,
            currency: $user->currency ?? $this->currencyForCountry($country),
            timezone: $user->timezone ?? null,
            latitude: isset($user->lat) ? (float) $user->lat : null,
            longitude: isset($user->lng) ? (float) $user->lng : null,
            source: 'profile',
        );
    }

    private function currencyForCountry(string $country): string
    {
        return match ($country) {
            'EG'    => 'EGP', 'SA' => 'SAR', 'AE' => 'AED',
            'KW'    => 'KWD', 'US' => 'USD',
            default => config('geo.default_currency', 'USD'),
        };
    }
}

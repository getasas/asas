<?php

declare(strict_types=1);

namespace App\Infrastructure\Geo\Resolvers;

use App\Contracts\Geo\GeoResolverInterface;
use App\Infrastructure\Geo\GeoContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Stevebauman\Location\Facades\Location;

/**
 * Resolves geo context from IP address via GeoIP lookup.
 *
 * Lowest priority resolver — used as fallback when headers and profile
 * don't provide location. Results are cached per IP for 6 hours to
 * avoid repeated GeoIP API calls.
 *
 * @package App\Infrastructure\Geo\Resolvers
 */
class IpGeoResolver implements GeoResolverInterface
{
    # ── Constants ─────────────────────────────────────────────────────────────

    /** @var int Cache TTL for IP lookups in minutes */
    private const CACHE_TTL_MINUTES = 360;

    /**
     * {@inheritdoc}
     */
    public function resolve(Request $request): mixed
    {
        $ip = $request->ip();

        if (! $ip) {
            return null;
        }

        $cacheKey = "geoip:{$ip}";

        $location = Cache::remember($cacheKey, now()->addMinutes(self::CACHE_TTL_MINUTES), function () use ($ip) {
            try {
                return Location::get($ip);
            } catch (\Throwable) {
                return null;
            }
        });

        if (! $location || ! $location->countryCode) {
            return null;
        }

        return new GeoContext(
            country: $location->countryCode,
            city: $location->cityName ?? null,
            currency: $this->currencyForCountry($location->countryCode),
            timezone: $location->timezone ?? null,
            latitude: is_numeric($location->latitude) ? (float) $location->latitude : null,
            longitude: is_numeric($location->longitude) ? (float) $location->longitude : null,
            source: 'ip',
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

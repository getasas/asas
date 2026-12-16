<?php

declare(strict_types=1);

namespace App\Infrastructure\Geo;

use App\Contracts\Geo\GeoResolverInterface;
use Illuminate\Http\Request;

/**
 * Request-scoped geographic context singleton.
 *
 * Resolved once per request by GeoContextMiddleware, then available globally
 * via GeoContext::current(). Provides the user's country, currency, coordinates,
 * and resolution source. Immutable once warmed — no code can change it mid-request.
 *
 * Resolution priority: header → user profile → IP geolocation → config default.
 *
 * @package App\Infrastructure\Geo
 *
 * @see GeoContextMiddleware
 * @see GeoResolverInterface
 *
 * @example
 * $country  = GeoContext::current()->country;   // "SA"
 * $currency = GeoContext::current()->currency;  // "SAR"
 * $source   = GeoContext::current()->source;    // "header"
 */
final class GeoContext
{
    # ── Static State ──────────────────────────────────────────────────────────

    /** @var self|null Singleton instance for the current request */
    private static ?self $instance = null;

    # ── Constructor ───────────────────────────────────────────────────────────

    # Public on purpose: GeoContext is an immutable value object. The request singleton is the private
    # static $instance that warmUp() sets; resolvers build a value and return it for warmUp() to keep.
    public function __construct(
        public readonly ?string $country,
        public readonly ?string $city,
        public readonly ?string $currency,
        public readonly ?string $timezone,
        public readonly ?float $latitude,
        public readonly ?float $longitude,
        public readonly string $source,
    ) {}

    # ── Lifecycle ─────────────────────────────────────────────────────────────

    /**
     * Warm up the geo context for the current request.
     *
     * Runs through configured resolvers in priority order until one succeeds.
     * Falls back to config defaults if all resolvers return null.
     * Called by GeoContextMiddleware — should NOT be called directly.
     *
     * @param  Request  $request  The incoming HTTP request
     * @return void
     */
    public static function warmUp(Request $request): void
    {
        # Try each resolver in priority order
        $resolvers = [
            app(Resolvers\HeaderGeoResolver::class),
            app(Resolvers\ProfileGeoResolver::class),
            app(Resolvers\IpGeoResolver::class),
        ];

        foreach ($resolvers as $resolver) {
            $result = $resolver->resolve($request);

            if ($result instanceof self) {
                self::$instance = $result;

                return;
            }
        }

        # Fallback to config defaults
        self::$instance = new self(
            country: config('geo.default_country', 'US'),
            city: null,
            currency: config('geo.default_currency', 'USD'),
            timezone: config('app.timezone', 'UTC'),
            latitude: null,
            longitude: null,
            source: 'default',
        );
    }

    /**
     * Get the current request's geo context.
     *
     * @return self|null The resolved context, or null if not yet warmed
     */
    public static function current(): ?self
    {
        return self::$instance;
    }

    /**
     * Create a context for non-HTTP usage (testing, jobs, CLI).
     *
     * @param  string  $country  Country code
     * @param  string  $currency  Currency code
     * @param  string|null  $city  Optional city name
     * @return self
     */
    public static function forContext(string $country, string $currency, ?string $city = null): self
    {
        return new self(
            country: $country,
            city: $city,
            currency: $currency,
            timezone: config('app.timezone', 'UTC'),
            latitude: null,
            longitude: null,
            source: 'explicit',
        );
    }

    /**
     * Clear the singleton — MUST be called between requests in Octane.
     *
     * @return void
     */
    public static function clear(): void
    {
        self::$instance = null;
    }
}

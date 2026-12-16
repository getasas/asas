<?php

declare(strict_types=1);

namespace App\Contracts\Geo;

use App\Infrastructure\Geo\GeoContext;
use App\Infrastructure\Geo\Resolvers\HeaderGeoResolver;
use App\Infrastructure\Geo\Resolvers\IpGeoResolver;
use App\Infrastructure\Geo\Resolvers\ProfileGeoResolver;
use Illuminate\Http\Request;

/**
 * Contract for geographic context resolvers.
 *
 * Each implementation attempts to resolve the user's geographic context
 * (country, city, coordinates, currency) from a specific source.
 * Resolvers are chained in priority order: header → profile → IP → default.
 *
 * @package App\Contracts\Geo
 *
 * @see GeoContext
 * @see HeaderGeoResolver
 * @see ProfileGeoResolver
 * @see IpGeoResolver
 */
interface GeoResolverInterface
{
    /**
     * Attempt to resolve geographic context from the given request.
     *
     * Returns a GeoContext instance if resolution succeeds, or null
     * to indicate this resolver cannot determine the context and the
     * chain should continue to the next resolver.
     *
     * @param  Request  $request  The incoming HTTP request
     * @return GeoContext|null Resolved context or null to pass to next resolver
     */
    public function resolve(Request $request): mixed;
}

<?php

declare(strict_types=1);

namespace App\Infrastructure\Geo;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware that resolves geographic context for the current request.
 *
 * Calls GeoContext::warmUp() which runs through the resolver chain.
 * After this middleware executes, GeoContext::current() is available
 * globally for the remainder of the request lifecycle.
 *
 * @package App\Infrastructure\Geo
 *
 * @see GeoContext
 */
class GeoContextMiddleware
{
    /**
     * @param  Request  $request  The incoming HTTP request
     * @param  Closure  $next  Next middleware in the stack
     * @return Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        GeoContext::warmUp($request);

        $response = $next($request);

        # Clear on response to prevent state leakage (Octane safety)
        GeoContext::clear();

        return $response;
    }
}

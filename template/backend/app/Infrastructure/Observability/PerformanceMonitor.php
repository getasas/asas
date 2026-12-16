<?php

declare(strict_types=1);

namespace App\Infrastructure\Observability;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Measures and reports request performance metrics.
 *
 * Records duration and memory usage per request (no query log). In non-production,
 * adds debug headers (X-Duration-Ms, X-Memory-MB). Logs slow
 * requests exceeding the configurable threshold.
 *
 * @package App\Infrastructure\Observability
 */
class PerformanceMonitor
{
    /**
     * @param  Request  $request  The incoming HTTP request
     * @param  Closure  $next  Next middleware in the stack
     * @return Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        $startTime   = microtime(true);
        $startMemory = memory_get_usage(true);

        $response = $next($request);

        $duration = round((microtime(true) - $startTime) * 1000, 2);
        $memory   = round((memory_get_usage(true) - $startMemory) / 1024 / 1024, 2);

        # Add debug headers in non-production environments
        if (! app()->isProduction()) {
            $response->headers->set('X-Duration-Ms', (string) $duration);
            $response->headers->set('X-Memory-MB', (string) $memory);
        }

        # Log slow requests for monitoring
        $threshold = config('observability.slow_request_threshold', 2000);
        if ($duration > $threshold) {
            Log::warning('Slow request detected', [
                'path'        => $request->path(),
                'method'      => $request->method(),
                'duration_ms' => $duration,
                'memory_mb'   => $memory,
            ]);
        }

        return $response;
    }
}

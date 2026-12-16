<?php

declare(strict_types=1);

namespace App\Infrastructure\Observability;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Generates or accepts a correlation ID and propagates it through the request.
 *
 * The correlation ID is a UUID that ties together all log entries, dispatched
 * jobs, and outgoing HTTP calls for a single request lifecycle. If the client
 * sends X-Correlation-ID, it's reused; otherwise, a new one is generated.
 *
 * @package App\Infrastructure\Observability
 *
 * @example
 * // Automatically available in logs after this middleware runs:
 * Log::info('Processing order'); // → {"correlation_id": "abc-123", "message": "Processing order"}
 */
class CorrelationIdMiddleware
{
    /**
     * @param  Request  $request  The incoming HTTP request
     * @param  Closure  $next  Next middleware in the stack
     * @return Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        $correlationId = $request->header('X-Correlation-ID', Str::uuid()->toString());

        # Store on request for access by other services
        $request->attributes->set('correlation_id', $correlationId);

        # Inject into all subsequent log entries for this request
        Log::shareContext(['correlation_id' => $correlationId]);

        $response = $next($request);

        # Echo back in response for client-side debugging
        $response->headers->set('X-Correlation-ID', $correlationId);

        return $response;
    }
}

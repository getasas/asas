<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers on every /api response, errors included. Decided by path, not by content type, so an API
 * answer that happens to be HTML is covered too. Other pages (docs UIs, Telescope) are left alone.
 * A header a route already set is not overwritten.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->is('api', 'api/*')) {
            return $response;
        }

        $headers = [
            'X-Content-Type-Options'  => 'nosniff',
            'X-Frame-Options'         => 'DENY',
            'Referrer-Policy'         => (string) config('security.headers.referrer_policy'),
            'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'",
        ];

        $maxAge = (int) config('security.headers.hsts_max_age');

        # Browsers ignore HSTS over http, so it is only sent over https.
        if ($maxAge > 0 && $request->isSecure()) {
            $headers['Strict-Transport-Security'] = 'max-age='.$maxAge;
        }

        foreach ($headers as $name => $value) {
            if ($value !== '' && ! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }
}

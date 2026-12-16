<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The one place that chooses the language of a request.
 *
 * Order: the first tag of the Accept-Language header, cut to its two letters ("en-US" is "en"), when it is
 * one of config('app.locales'); otherwise config('app.locale'). The signed-in user's saved locale is not read
 * here: it is for messages sent outside a request (push, SMS, mail, queues).
 */
class SetLocale
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale($this->fromHeader((string) $request->header('Accept-Language')) ?? config('app.locale'));

        return $next($request);
    }

    private function fromHeader(string $header): ?string
    {
        # "en-US,en;q=0.9,ar;q=0.8" -> "en-US" -> "en"
        $first  = trim(explode(';', explode(',', $header)[0])[0]);
        $locale = strtolower(substr($first, 0, 2));

        return in_array($locale, config('app.locales', ['ar', 'en']), true) ? $locale : null;
    }
}

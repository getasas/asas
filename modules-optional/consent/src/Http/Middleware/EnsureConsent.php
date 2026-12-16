<?php

declare(strict_types=1);

namespace Modules\Consent\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Modules\Consent\Services\ConsentService;
use Modules\Consent\Support\ConsentRefusal;
use Symfony\Component\HttpFoundation\Response;

/**
 * Alias `consent`: a signed-in user who has not accepted a required version gets 403 CONSENT_REQUIRED.
 * Guests, admin accounts and the routes in consent.open_routes pass.
 */
class EnsureConsent
{
    public function __construct(private readonly ConsentService $service) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = auth('api')->user();
        $name = (string) $request->route()?->getName();

        if ($user === null || $user->isAdminAccount() || Str::is((array) config('consent.open_routes'), $name)) {
            return $next($request);
        }

        $pending = $this->service->pendingKinds((int) $user->getKey());

        if ($pending === []) {
            return $next($request);
        }

        return ConsentRefusal::make($this->service, $pending, __('Please accept the latest privacy policy and terms to continue.'), 403);
    }
}

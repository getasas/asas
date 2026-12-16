<?php

declare(strict_types=1);

namespace Modules\Consent\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Consent\Services\ConsentService;
use Modules\Consent\Support\ConsentRefusal;
use Symfony\Component\HttpFoundation\Response;

/**
 * On identity's register route, when consent.signup is required: the request must carry the ids of the versions the
 * user ticked, in `consents`. It only checks; the record is written when the account is created, from the
 * same ids sent with the code.
 */
class RequireSignupConsent
{
    public function __construct(private readonly ConsentService $service) {}

    public function handle(Request $request, Closure $next): Response
    {
        $missing = config('consent.signup') === 'required' ? $this->service->missingFrom((array) $request->input('consents', [])) : [];

        if ($missing === []) {
            return $next($request);
        }

        return ConsentRefusal::make($this->service, $missing, __('You must accept the privacy policy and terms to sign up.'), 422);
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ActiveMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (auth('api')->check()) {
            $user    = auth('api')->user();
            $message = '';

            if ($user->isInActiveUser) {
                $message = __('Your account has been deactivated, contact with the administrator.');
            }

            if ($user->role?->isInActiveRole) {
                $message = __('Your role has been deactivated, contact with the administrator.');
            }

            return ! empty($message) ? json($message, status: 'fail', headerStatus: Response::HTTP_FORBIDDEN) : $next($request);
        }

        return $next($request);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Auth\SignInPolicy;
use Closure;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class LimitAuthAttempts
{
    public function handle(Request $request, Closure $next): Response
    {
        $route   = (string) $request->route()?->getName();
        $isLogin = in_array($route, (array) config('rate-limit.routes.login'), true);
        $max     = (int) config($isLogin ? 'rate-limit.login_per_minute' : 'rate-limit.auth_per_minute');

        if ($max <= 0) {
            return $next($request);
        }

        $login   = $request->input('login');
        $subject = '';

        if ($isLogin && is_string($login)) {
            $field   = SignInPolicy::field($login);
            $subject = $field !== null
                ? $field.':'.mb_strtolower(SignInPolicy::normalize($field, $login))
                : mb_strtolower(trim($login));
        }

        $key     = 'auth-limit:'.sha1($route.'|'.$subject.'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($key, $max)) {
            throw new ThrottleRequestsException;
        }

        RateLimiter::hit($key, 60);

        return $next($request);
    }
}

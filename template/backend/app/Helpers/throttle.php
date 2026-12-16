<?php

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

if (! function_exists('throttle')) {
    /**
     * @throws ValidationException
     */
    function throttle(string $key, int $maxAttempts = 3, int $decaySeconds = 60, string $field = 'request'): void
    {
        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            $seconds = RateLimiter::availableIn($key);

            throw ValidationException::withMessages([
                $field => __('Too many attempts. Please wait :seconds seconds.', ['seconds' => $seconds]),
            ]);
        }

        RateLimiter::hit($key, $decaySeconds);
    }
}

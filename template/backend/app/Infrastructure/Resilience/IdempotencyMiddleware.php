<?php

declare(strict_types=1);

namespace App\Infrastructure\Resilience;

use App\Core\Exceptions\IdempotencyException;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Makes a write request safe to retry.
 *
 * The client sends an `Idempotency-Key` header. The first request runs and its
 * response is stored; a repeat with the same key and the same request gets the
 * stored response back without running again (header `Idempotent-Replayed: true`).
 *
 *     Route::post('orders', ...)->middleware('idempotency');           // key optional
 *     Route::post('payments', ...)->middleware('idempotency:required'); // key mandatory
 *
 * - The key is scoped to the user (or the IP for guests), the method and the path.
 * - Same key with a different body is refused (422), never replayed.
 * - Same key while the first request is still running is refused (409); the lock is atomic.
 * - Server errors (5xx) are not stored, so a failed attempt can be retried.
 * - Stored for `resilience.idempotency_ttl` seconds.
 *
 * Needs a cache store that supports locks (redis, database, file, memcached, array).
 *
 * @throws IdempotencyException
 */
class IdempotencyMiddleware
{
    private const WRITE_METHODS = ['POST', 'PUT', 'PATCH'];

    public function handle(Request $request, Closure $next, string $mode = 'optional'): Response
    {
        if (! in_array($request->method(), self::WRITE_METHODS, true)) {
            return $next($request);
        }

        $key = (string) $request->header('Idempotency-Key');

        if ($key === '') {
            return $mode === 'required' ? throw IdempotencyException::keyRequired() : $next($request);
        }

        if (preg_match('/^[A-Za-z0-9_-]{8,100}$/', $key) !== 1) {
            throw IdempotencyException::keyInvalid();
        }

        $owner       = $request->user()?->getAuthIdentifier() ?? 'ip:'.$request->ip();
        $cacheKey    = 'idempotency:'.sha1($owner.'|'.$request->method().'|'.$request->path().'|'.$key);
        $fingerprint = sha1($request->method().'|'.$request->path().'|'.$request->getContent());

        $stored = Cache::get($cacheKey);

        if (is_array($stored)) {
            return $this->replay($stored, $fingerprint);
        }

        $lock = Cache::lock($cacheKey.':lock', (int) config('resilience.idempotency_lock_seconds', 30));

        if (! $lock->get()) {
            throw IdempotencyException::inProgress();
        }

        try {
            // Another request may have finished between the first read and the lock.
            $stored = Cache::get($cacheKey);

            if (is_array($stored)) {
                return $this->replay($stored, $fingerprint);
            }

            $response = $next($request);

            if ($response->getStatusCode() < 500) {
                Cache::put($cacheKey, [
                    'fingerprint'  => $fingerprint,
                    'status'       => $response->getStatusCode(),
                    'body'         => (string) $response->getContent(),
                    'content_type' => $response->headers->get('Content-Type', 'application/json'),
                ], (int) config('resilience.idempotency_ttl', 86400));
            }

            return $response;
        } finally {
            $lock->release();
        }
    }

    /** @param array{fingerprint: string, status: int, body: string, content_type: string} $stored */
    private function replay(array $stored, string $fingerprint): Response
    {
        if (! hash_equals($stored['fingerprint'], $fingerprint)) {
            throw IdempotencyException::keyReused();
        }

        return new Response($stored['body'], $stored['status'], [
            'Content-Type'        => $stored['content_type'],
            'Idempotent-Replayed' => 'true',
        ]);
    }
}

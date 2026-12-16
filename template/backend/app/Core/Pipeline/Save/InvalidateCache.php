<?php

declare(strict_types=1);

namespace App\Core\Pipeline\Save;

use App\Contracts\Cache\SmartCacheInterface;
use Closure;

/**
 * Bumps the cache version counter for the model's table after save.
 *
 * Ensures all cached responses referencing this table automatically
 * miss on next read — no manual Cache::forget() needed anywhere.
 * Runs AFTER the save completes to avoid premature invalidation.
 *
 * @package App\Core\Pipeline\Save
 *
 * @see SmartCacheInterface
 */
class InvalidateCache
{
    /**
     * @param  array  $payload  [$request, $model, $service]
     * @param  Closure  $next  Next pipe in the chain
     * @return mixed
     */
    public function __invoke(array $payload, Closure $next): mixed
    {
        [$request, $model, $service] = $payload;

        # Let the save complete first, then invalidate
        $result = $next([$request, $model, $service]);

        # Bump version counter for this model's table
        try {
            app(SmartCacheInterface::class)->bumpVersion($model->getTable());
        } catch (\Throwable) {
            # Cache invalidation failure should never break the save
        }

        return $result;
    }
}

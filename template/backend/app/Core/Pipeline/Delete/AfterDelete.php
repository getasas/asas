<?php

declare(strict_types=1);

namespace App\Core\Pipeline\Delete;

use App\Contracts\Audit\AuditServiceInterface;
use App\Contracts\Cache\SmartCacheInterface;
use Closure;

/**
 * Handles post-deletion side effects: audit, cache invalidation, and hooks.
 *
 * Combines afterDestroy() hook invocation, audit trail logging, and cache
 * version bumping into a single terminal pipe to keep the delete pipeline lean.
 *
 * @package App\Core\Pipeline\Delete
 *
 * @see AuditServiceInterface
 * @see SmartCacheInterface
 */
class AfterDelete
{
    /**
     * @param  array  $payload  ['model' => Model, 'service' => BaseCRUDService]
     * @param  Closure  $next  Next pipe in the chain
     * @return mixed
     */
    public function __invoke(array $payload, Closure $next): mixed
    {
        ['model' => $model, 'service' => $service] = $payload;

        # Invoke service hook
        if (method_exists($service, 'afterDestroy')) {
            $service->afterDestroy($model);
        }

        # Log deletion to audit trail
        try {
            app(AuditServiceInterface::class)->logDeletion($model);
        } catch (\Throwable) {
            # Audit failure should never break the delete operation
        }

        # Bust cache for this table
        try {
            app(SmartCacheInterface::class)->bumpVersion($model->getTable());
        } catch (\Throwable) {
            # Cache failure is non-critical
        }

        return $next($payload);
    }
}

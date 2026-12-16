<?php

declare(strict_types=1);

namespace App\Core\Pipeline\Save;

use Closure;

/**
 * Invokes the service's syncRelations() hook for pivot/relation syncing.
 *
 * Called after SaveModel so the model has a primary key, allowing
 * belongsToMany sync, hasMany creation, and other relation operations.
 *
 * @package App\Core\Pipeline\Save
 */
class SyncRelations
{
    /**
     * @param  array  $payload  [$request, $model, $service]
     * @param  Closure  $next  Next pipe in the chain
     * @return mixed
     */
    public function __invoke(array $payload, Closure $next): mixed
    {
        [$request, $model, $service] = $payload;

        if (method_exists($service, 'syncRelations')) {
            $service->syncRelations($request, $model);
        }

        return $next([$request, $model, $service]);
    }
}

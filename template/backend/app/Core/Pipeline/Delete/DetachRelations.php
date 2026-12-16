<?php

declare(strict_types=1);

namespace App\Core\Pipeline\Delete;

use Closure;

/**
 * Detaches or deletes related models before the primary deletion.
 *
 * Invokes the service's deleteRelations() method to handle cascade
 * deletions, pivot detaching, or polymorphic cleanup that the
 * database constraints don't cover.
 *
 * @package App\Core\Pipeline\Delete
 */
class DetachRelations
{
    /**
     * @param  array  $payload  ['model' => Model, 'service' => BaseCRUDService]
     * @param  Closure  $next  Next pipe in the chain
     * @return mixed
     */
    public function __invoke(array $payload, Closure $next): mixed
    {
        ['model' => $model, 'service' => $service] = $payload;

        if (method_exists($service, 'deleteRelations')) {
            $service->deleteRelations($model);
        }

        return $next($payload);
    }
}

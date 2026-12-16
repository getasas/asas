<?php

declare(strict_types=1);

namespace App\Core\Pipeline\Delete;

use Closure;

/**
 * Removes media files associated with the model being deleted.
 *
 * Invokes the service's cleanupMedia() method if defined. Models
 * with polymorphic media relations should use this pipe to ensure
 * orphaned files are removed from storage.
 *
 * @package App\Core\Pipeline\Delete
 */
class CleanupMedia
{
    /**
     * @param  array  $payload  ['model' => Model, 'service' => BaseCRUDService]
     * @param  Closure  $next  Next pipe in the chain
     * @return mixed
     */
    public function __invoke(array $payload, Closure $next): mixed
    {
        ['model' => $model, 'service' => $service] = $payload;

        if (method_exists($service, 'cleanupMedia')) {
            $service->cleanupMedia($model);
        }

        return $next($payload);
    }
}

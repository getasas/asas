<?php

declare(strict_types=1);

namespace App\Core\Pipeline\Delete;

use Closure;

/**
 * Invokes the service's beforeDestroy() hook before deletion.
 *
 * Used for pre-deletion checks: verifying the model can be deleted,
 * checking for blocking dependencies, or capturing state for logging.
 *
 * @package App\Core\Pipeline\Delete
 */
class BeforeDelete
{
    /**
     * @param  array  $payload  ['model' => Model, 'service' => BaseCRUDService]
     * @param  Closure  $next  Next pipe in the chain
     * @return mixed
     */
    public function __invoke(array $payload, Closure $next): mixed
    {
        ['model' => $model, 'service' => $service] = $payload;

        if (method_exists($service, 'beforeDestroy')) {
            $service->beforeDestroy($model);
        }

        return $next($payload);
    }
}

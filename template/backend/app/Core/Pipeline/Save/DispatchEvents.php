<?php

declare(strict_types=1);

namespace App\Core\Pipeline\Save;

use Closure;

/**
 * Dispatches domain events after a successful save.
 *
 * Invokes the service's dispatchEvents() method if defined, allowing
 * each service to fire appropriate domain events (OrderCreated,
 * UserUpdated, etc.) without coupling event logic to the save flow.
 *
 * @package App\Core\Pipeline\Save
 */
class DispatchEvents
{
    /**
     * @param  array  $payload  [$request, $model, $service]
     * @param  Closure  $next  Next pipe in the chain
     * @return mixed
     */
    public function __invoke(array $payload, Closure $next): mixed
    {
        [$request, $model, $service] = $payload;

        if (method_exists($service, 'dispatchEvents')) {
            $service->dispatchEvents($request, $model);
        }

        return $next([$request, $model, $service]);
    }
}

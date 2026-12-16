<?php

declare(strict_types=1);

namespace App\Core\Pipeline\Save;

use Closure;

/**
 * Handles media attachment/detachment after model save.
 *
 * Invokes the service's handleMedia() method if defined, allowing
 * each service to define its own media handling logic (upload,
 * attach, replace, detach) without polluting the save flow.
 *
 * @package App\Core\Pipeline\Save
 */
class HandleMedia
{
    /**
     * @param  array  $payload  [$request, $model, $service]
     * @param  Closure  $next  Next pipe in the chain
     * @return mixed
     */
    public function __invoke(array $payload, Closure $next): mixed
    {
        [$request, $model, $service] = $payload;

        if (method_exists($service, 'handleMedia')) {
            $service->handleMedia($request, $model);
        }

        return $next([$request, $model, $service]);
    }
}

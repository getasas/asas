<?php

declare(strict_types=1);

namespace App\Core\Pipeline\Save;

use Closure;

/**
 * Invokes the service's afterSave() hook for post-save side effects.
 *
 * The final pipe in the save pipeline — used for non-critical operations
 * like sending confirmation emails, updating counters, or triggering
 * external webhooks that shouldn't block the response.
 *
 * @package App\Core\Pipeline\Save
 */
class AfterSave
{
    /**
     * @param  array  $payload  [$request, $model, $service]
     * @param  Closure  $next  Next pipe in the chain
     * @return mixed
     */
    public function __invoke(array $payload, Closure $next): mixed
    {
        [$request, $model, $service] = $payload;

        if (method_exists($service, 'afterSave')) {
            $service->afterSave($request, $model);
        }

        return $next([$request, $model, $service]);
    }
}

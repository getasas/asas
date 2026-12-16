<?php

declare(strict_types=1);

namespace App\Core\Pipeline\Save;

use Closure;

/**
 * Invokes the service's beforeSave() hook for pre-save customization.
 *
 * If beforeSave() returns an array, it overrides the fillable data
 * for the FillModel pipe — useful when the service needs to compute
 * or transform data before persistence.
 *
 * @package App\Core\Pipeline\Save
 */
class BeforeSave
{
    /**
     * @param  array  $payload  [$request, $model, $service]
     * @param  Closure  $next  Next pipe in the chain
     * @return mixed
     */
    public function __invoke(array $payload, Closure $next): mixed
    {
        [$request, $model, $service] = $payload;

        if (method_exists($service, 'beforeSave')) {
            $overrides = $service->beforeSave($request, $model);

            # Allow beforeSave to override fillable data for FillModel pipe
            if (is_array($overrides)) {
                $request->attributes->set('__fillableData', $overrides);
            }
        }

        return $next([$request, $model, $service]);
    }
}

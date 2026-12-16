<?php

declare(strict_types=1);

namespace App\Core\Pipeline\Save;

use Closure;

/**
 * Fills the model with validated request data or overridden data from BeforeSave.
 *
 * Checks for '__fillableData' attribute (set by BeforeSave when it returns
 * an array), falling back to the request's validated() data.
 *
 * @package App\Core\Pipeline\Save
 */
class FillModel
{
    /**
     * @param  array  $payload  [$request, $model, $service]
     * @param  Closure  $next  Next pipe in the chain
     * @return mixed
     */
    public function __invoke(array $payload, Closure $next): mixed
    {
        [$request, $model, $service] = $payload;

        # Use override data from BeforeSave if available, otherwise use validated input
        $fillable = $request->attributes->get('__fillableData', $request->validated());

        $model->fill($fillable);

        return $next([$request, $model, $service]);
    }
}

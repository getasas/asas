<?php

declare(strict_types=1);

namespace App\Core\Pipeline\Save;

use Closure;

/**
 * Persists the model to the database.
 *
 * This is the point of no return — after this pipe, the model has
 * a primary key and subsequent pipes can rely on its persisted state.
 *
 * @package App\Core\Pipeline\Save
 */
class SaveModel
{
    /**
     * @param  array  $payload  [$request, $model, $service]
     * @param  Closure  $next  Next pipe in the chain
     * @return mixed
     */
    public function __invoke(array $payload, Closure $next): mixed
    {
        [$request, $model, $service] = $payload;

        $model->save();

        return $next([$request, $model, $service]);
    }
}

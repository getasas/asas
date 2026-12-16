<?php

declare(strict_types=1);

namespace App\Core\Pipeline\Delete;

use Closure;

/**
 * Performs the actual model deletion from the database.
 *
 * Respects soft deletes if the model uses the SoftDeletes trait.
 * After this pipe executes, the model is removed (or soft-deleted)
 * and subsequent pipes handle post-deletion cleanup.
 *
 * @package App\Core\Pipeline\Delete
 */
class DeleteModel
{
    /**
     * @param  array  $payload  ['model' => Model, 'service' => BaseCRUDService]
     * @param  Closure  $next  Next pipe in the chain
     * @return mixed
     */
    public function __invoke(array $payload, Closure $next): mixed
    {
        ['model' => $model] = $payload;

        $model->delete();

        return $next($payload);
    }
}

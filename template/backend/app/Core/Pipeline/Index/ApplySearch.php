<?php

declare(strict_types=1);

namespace App\Core\Pipeline\Index;

use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * Applies full-text search across the model's searchable fields.
 *
 * Reads the 'search' parameter from the request and performs a
 * case-insensitive LIKE search across all fields defined in the
 * model's $searchableFields. Supports translated attributes via
 * whereHas on the translations relation.
 *
 * @package App\Core\Pipeline\Index
 */
class ApplySearch
{
    /**
     * @param  array  $payload  ['request' => Request, 'query' => Builder, 'model' => Model]
     * @param  Closure  $next  Next pipe in the chain
     * @return mixed
     */
    public function __invoke(array $payload, Closure $next): mixed
    {
        $request = $payload['request'];
        $query   = &$payload['query'];
        $model   = $payload['model'];

        $search = $request->get('search');

        if (! $search) {
            return $next($payload);
        }

        $searchable           = $model->searchableFields     ?? [];
        $translatedAttributes = $model->translatedAttributes ?? [];
        $term                 = '%'.mb_strtolower(escape_like((string) $search)).'%';

        if (empty($searchable)) {
            return $next($payload);
        }

        $query->where(function (Builder $q) use ($searchable, $translatedAttributes, $term) {
            foreach ($searchable as $field) {
                if (in_array($field, $translatedAttributes)) {
                    # Search through translation relation for translated fields
                    $q->orWhereHas('translations', function (Builder $tq) use ($field, $term) {
                        $wrapped = $tq->getQuery()->grammar->wrap($field);
                        $tq->whereRaw("LOWER(CAST({$wrapped} AS CHAR)) LIKE ? ESCAPE '!'", [$term]);
                    });
                } else {
                    $wrapped = $q->getQuery()->grammar->wrap($field);
                    $q->orWhereRaw("LOWER(CAST({$wrapped} AS CHAR)) LIKE ? ESCAPE '!'", [$term]);
                }
            }
        });

        return $next($payload);
    }
}

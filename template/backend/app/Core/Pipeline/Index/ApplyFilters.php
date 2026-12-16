<?php

declare(strict_types=1);

namespace App\Core\Pipeline\Index;

use Closure;

/**
 * Applies key-value filters from the request to the index query.
 *
 * Reads the 'filters' parameter from the request and applies where
 * clauses for each field present in the model's $searchableFields.
 * Supports date fields, custom scopes, and direct equality matching.
 *
 * @package App\Core\Pipeline\Index
 */
class ApplyFilters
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

        $filters          = $request->get('filters', []);
        $searchableFields = $model->searchableFields ?? [];

        if (! is_array($filters) || empty($filters) || empty($searchableFields)) {
            return $next($payload);
        }

        foreach ($filters as $field => $value) {
            if (! in_array($field, $searchableFields) || $value === null || $value === '') {
                continue;
            }

            # Delegate to model scope if one exists for this field
            if (method_exists($model, 'scope'.ucfirst($field))) {
                $query->{$field}($value);
            } else {
                $query->where($field, $value);
            }
        }

        return $next($payload);
    }
}

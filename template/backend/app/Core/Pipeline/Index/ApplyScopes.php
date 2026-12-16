<?php

declare(strict_types=1);

namespace App\Core\Pipeline\Index;

use Closure;

/**
 * Applies model-level scopes to the index query.
 *
 * Invokes the model's scopeFilter() if it exists and the request
 * contains filter parameters. This allows models to define their
 * own filtering logic via local scopes.
 *
 * @package App\Core\Pipeline\Index
 */
class ApplyScopes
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

        # Apply model's own filter scope if available
        if (method_exists($model, 'scopeFilter')) {
            $query->filter($request->get('filters', $request->all()));
        }

        return $next($payload);
    }
}

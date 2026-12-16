<?php

declare(strict_types=1);

namespace App\Core\Pipeline\Index;

use Closure;

/**
 * Applies pagination to the index query.
 *
 * This pipe is intentionally minimal — pagination is typically handled
 * by the service's index() method directly. This pipe exists for
 * pipelines that need pagination as a composable step rather than
 * a terminal operation in the service.
 *
 * @package App\Core\Pipeline\Index
 */
class ApplyPagination
{
    # ── Constants ─────────────────────────────────────────────────────────────

    /** @var int Maximum items per page to prevent abuse */
    private const MAX_PER_PAGE = 100;

    /**
     * @param  array  $payload  ['request' => Request, 'query' => Builder, 'model' => Model]
     * @param  Closure  $next  Next pipe in the chain
     * @return mixed
     */
    public function __invoke(array $payload, Closure $next): mixed
    {
        # Pagination is applied at the service level, not in the pipeline
        # This pipe is a no-op placeholder for pipeline completeness
        # Override in specific implementations if needed

        return $next($payload);
    }
}

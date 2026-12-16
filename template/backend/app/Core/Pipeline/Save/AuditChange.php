<?php

declare(strict_types=1);

namespace App\Core\Pipeline\Save;

use App\Contracts\Audit\AuditServiceInterface;
use App\Infrastructure\Audit\NullAuditService;
use Closure;

/**
 * Dispatches an async audit log job after model save.
 *
 * Captures the model's changes and queues the audit write — never
 * blocking the request. Audit failure is silently logged and never
 * impacts the response time.
 *
 * @package App\Core\Pipeline\Save
 *
 * @see AuditServiceInterface
 */
class AuditChange
{
    /**
     * @param  array  $payload  [$request, $model, $service]
     * @param  Closure  $next  Next pipe in the chain
     * @return mixed
     */
    public function __invoke(array $payload, Closure $next): mixed
    {
        [$request, $model, $service] = $payload;

        # Process the rest of the pipeline first so we audit the final state
        $result = $next([$request, $model, $service]);

        # Nothing to record (and no job to queue) when the audit module is not installed
        if (app(AuditServiceInterface::class) instanceof NullAuditService) {
            return $result;
        }

        # Dispatch audit asynchronously — zero latency cost on the request
        try {
            $changes    = $model->getChanges();
            $original   = $model->getOriginal();
            $modelClass = get_class($model);
            $modelId    = $model->getKey();

            if (! empty($changes)) {
                dispatch(function () use ($modelClass, $modelId, $changes, $original) {
                    try {
                        app(AuditServiceInterface::class)->logChange(
                            $modelClass::find($modelId),
                            $changes,
                            $original
                        );
                    } catch (\Throwable) {
                        # Audit failure is non-critical
                    }
                })->afterCommit()->onQueue('audit');
            }
        } catch (\Throwable) {
            # Audit dispatch failure should never break the save
        }

        return $result;
    }
}

<?php

declare(strict_types=1);

namespace Modules\Audit\Services;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Audit\Models\AuditLog;

/**
 * Audit log read service.
 *
 * Provides filtered, paginated listing of audit trail entries.
 * Read-only — audit logs cannot be modified or deleted via API.
 *
 * @package Modules\Audit\Services
 */
class AuditLogService
{
    # ── Public API ────────────────────────────────────────────────────────────

    /**
     * List audit logs with optional filters.
     */
    public function index(Request $request): JsonResponse
    {
        $query = AuditLog::query()->with('actor:id,full_name,email')->latest('created_at');

        # Apply filters
        if ($model = $request->get('model')) {
            $query->forModel($model);
        }

        if ($actorId = $request->get('actor_id')) {
            $query->byActor((int) $actorId);
        }

        if ($action = $request->get('action')) {
            $query->ofAction($action);
        }

        $query->filterByDate($request->get('from'), $request->get('to'));

        # Paginate
        $perPage = max(1, min((int) ($request->get('per_page') ?? 25), 100));
        $result  = $query->paginate($perPage);

        return json($result, __('Audit logs retrieved'));
    }
}

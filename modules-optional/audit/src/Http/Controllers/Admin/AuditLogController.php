<?php

declare(strict_types=1);

namespace Modules\Audit\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Audit\Services\AuditLogService;

/**
 * Admin audit log viewer — thin delegation.
 */
class AuditLogController extends Controller
{
    public function __construct(
        private readonly AuditLogService $service,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return $this->service->index($request);
    }
}

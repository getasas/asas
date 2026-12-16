<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Notification\SendNotificationRequest;
use App\Services\Admin\Commands\NotificationCommandService;
use App\Services\Admin\Queries\NotificationQueryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Admin notification management endpoints.
 *
 * Handles listing sent notifications and dispatching new ones
 * (broadcast or targeted). Delegates to query and command services.
 */
class NotificationController extends Controller
{
    # ── Constructor ───────────────────────────────────────────────────────────

    public function __construct(
        private readonly NotificationQueryService $queries,
        private readonly NotificationCommandService $commands,
    ) {}

    # ── Endpoints ─────────────────────────────────────────────────────────────

    public function index(Request $request): JsonResponse
    {
        return $this->queries->index($request);
    }

    public function send(SendNotificationRequest $request): JsonResponse
    {
        return $this->commands->send($request->validated());
    }
}

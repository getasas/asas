<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Shared;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use App\Services\Shared\Notifications\NotificationService;

/**
 * Shared notification controller — 5 standard endpoints.
 *
 * Used by both admin and client sides via shared routes.
 *
 * @package App\Http\Controllers\Api\V1\Shared
 */
class NotificationController extends Controller
{
    public function __construct(
        private readonly NotificationService $service,
    ) {}

    /**
     * List notifications (paginated, with unread count).
     */
    public function index(): JsonResponse
    {
        return $this->service->getNotifications();
    }

    /**
     * Mark a single notification as read.
     */
    public function show(string $id): JsonResponse
    {
        return $this->service->readNotification($id);
    }

    /**
     * Delete a single notification.
     */
    public function destroy(string $id): JsonResponse
    {
        return $this->service->deleteNotification($id);
    }

    /**
     * Mark all notifications as read.
     */
    public function markAllRead(): JsonResponse
    {
        return $this->service->markAllAsRead();
    }

    /**
     * Clear (delete) all notifications.
     */
    public function clearAll(): JsonResponse
    {
        return $this->service->clearAll();
    }
}

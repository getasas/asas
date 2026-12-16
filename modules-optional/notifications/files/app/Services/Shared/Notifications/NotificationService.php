<?php

declare(strict_types=1);

namespace App\Services\Shared\Notifications;

use App\Support\Modules\CurrentUser;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use App\Http\Resources\Shared\NotificationResource;

/**
 * Shared notification service — works for both admin and client users.
 *
 * Provides 5 standard endpoints:
 * 1. list (paginated with unread count)
 * 2. show / mark as read
 * 3. delete single
 * 4. mark all as read
 * 5. clear all (delete all)
 *
 * @package App\Services\Shared\Notifications
 */
class NotificationService
{
    # ── Properties ────────────────────────────────────────────────────────────

    # ── Current user ──────────────────────────────────────────────────────────

    /** Resolved per call, never cached: the service may be built before authentication. */
    protected function currentUser(): ?Authenticatable
    {
        return CurrentUser::get();
    }

    # ── Public API ────────────────────────────────────────────────────────────

    /**
     * List notifications (paginated) with unread count.
     */
    public function getNotifications(): JsonResponse
    {
        $userType = match ($this->currentUser()?->user_type ?? null) {
            'super_admin' => 'super_admin',
            'supervisor'  => 'supervisor',
            default       => 'client',
        };

        $notifications = $this->currentUser()->notifications()->latest()->paginate(15);

        NotificationResource::wrap($userType.'_notifications');

        return json([
            'unread_count'  => $this->currentUser()->unreadNotifications()->count(),
            'notifications' => NotificationResource::collection($notifications)->response()->getData(),
        ], __('Notifications retrieved successfully'));
    }

    /**
     * Mark a single notification as read.
     */
    public function readNotification($id): JsonResponse
    {
        $notification = $this->resolveModel($id);

        if ($notification instanceof JsonResponse) {
            return $notification;
        }

        $notification->markAsRead();

        return json(null, __('Notification marked as read'));
    }

    /**
     * Delete a single notification.
     */
    public function deleteNotification($id): JsonResponse
    {
        $notification = $this->resolveModel($id);

        if ($notification instanceof JsonResponse) {
            return $notification;
        }

        $notification->delete();

        return json(null, __('Notification deleted successfully'));
    }

    /**
     * Mark ALL notifications as read for the current user.
     */
    public function markAllAsRead(): JsonResponse
    {
        $this->currentUser()->unreadNotifications()->update(['read_at' => now()]);

        return json(null, __('All notifications marked as read'));
    }

    /**
     * Clear ALL notifications for the current user.
     */
    public function clearAll(): JsonResponse
    {
        $this->currentUser()->notifications()->delete();

        return json(null, __('All notifications cleared'));
    }

    # ── Internal ──────────────────────────────────────────────────────────────

    /**
     * Resolve a notification owned by the current user, or return 404.
     */
    private function resolveModel($id): mixed
    {
        $notification = $this->currentUser()->notifications()->where('id', $id)->first();

        if (! $notification) {
            return json(__('Notification not found'), status: 'fail', headerStatus: 404);
        }

        return $notification;
    }
}

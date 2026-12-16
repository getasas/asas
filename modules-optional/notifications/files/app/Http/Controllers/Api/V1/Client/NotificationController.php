<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Client;

use App\Http\Controllers\Controller;
use App\Http\Requests\Client\Notification\NotificationMarkReadRequest;
use App\Http\Requests\Client\Notification\NotificationPreferencesRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Client notification endpoints — thin delegation.
 *
 * @package App\Http\Controllers\Api\V1\Client
 */
class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $perPage = max(1, min((int) ($request->get('per_page') ?? 20), 50));

        $result = $request->user()->notifications()->latest()->paginate($perPage);

        return json($result, __('Notifications retrieved'));
    }

    public function markRead(NotificationMarkReadRequest $request): JsonResponse
    {
        $user = $request->user();

        if ($request->boolean('all')) {
            $user->unreadNotifications->markAsRead();
        } elseif ($request->filled('ids')) {
            $user->notifications()->whereIn('id', $request->input('ids'))->update(['read_at' => now()]);
        }

        return json(null, __('Notifications marked as read'));
    }

    public function preferences(NotificationPreferencesRequest $request): JsonResponse
    {
        $request->user()->update($request->validated());

        return json(null, __('Preferences updated'));
    }
}

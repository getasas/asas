<?php

declare(strict_types=1);

namespace App\Services\Admin\Commands;

use App\Models\User;
use App\Notifications\GeneralNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Notification;

class NotificationCommandService
{
    public function send(array $data): JsonResponse
    {
        $users = $data['target'] === 'broadcast'
            ? User::where('is_active', true)->get()
            : User::whereIn('id', $data['user_ids'] ?? [])->get();

        Notification::send($users, new GeneralNotification($data['body'], ['title' => $data['title']]));

        return json(['recipients_count' => $users->count()], __('Notification sent successfully'));
    }
}

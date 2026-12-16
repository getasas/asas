<?php

declare(strict_types=1);

namespace App\Notifications\Channels;

use App\Infrastructure\Push\PushMessage;
use App\Jobs\SendPushJob;
use App\Models\User;
use Illuminate\Notifications\Notification;
use Modules\Devices\Models\Device;

/**
 * Sends a notification as push to every device of the notifiable, which must be the identity User model (device rows
 * belong to users, so another kind of notifiable never matches them by id). The notification provides
 * toPush($notifiable): PushMessage. Without the devices module, or without devices, nothing happens.
 */
class PushChannel
{
    public function send(object $notifiable, Notification $notification): void
    {
        if (! $notifiable instanceof User || ! class_exists(Device::class) || ! method_exists($notification, 'toPush')) {
            return;
        }

        /** @var PushMessage $message */
        $message = $notification->toPush($notifiable);

        Device::query()->where('user_id', $notifiable->getKey())->pluck('id')->each(
            fn (int $id) => SendPushJob::dispatch($id, $message->title, $message->body, $message->data)
        );
    }
}

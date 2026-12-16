<?php

namespace App\Notifications\Channels;

use Illuminate\Notifications\Notification;

class InboxDatabaseChannel extends \Illuminate\Notifications\Channels\DatabaseChannel
{
    public function send($notifiable, $notification)
    {
        return $notifiable->routeNotificationFor('database', $notification)->create(
            $this->buildPayload($notifiable, $notification)
        );
    }

    protected function buildPayload($notifiable, Notification $notification): array
    {
        return [
            'id'                    => $notification->id,
            'type'                  => method_exists($notification, 'databaseType') ? $notification->databaseType($notifiable) : get_class($notification),
            'data'                  => $this->getData($notifiable, $notification),
            'read_at'               => null,
            'admin_notification_id' => property_exists($notification, 'admin_notification_id') ? $notification?->admin_notification_id : null,
        ];
    }
}

<?php

namespace App\Traits;

trait NotificationChannelResolver
{
    /**
     * Default channels. Push, mail, SMS and realtime are added by the notifications module.
     */
    protected function resolveChannels(mixed $notifiable, $notification_type): array
    {
        return ['database'];
    }
}

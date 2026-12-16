<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Support;

use App\Notifications\GeneralNotification;
use Modules\Subscriptions\Models\Subscription;

/** Inbox notices to the paying user, when the notifications module is installed (nothing happens without it). */
final class Notices
{
    public static function available(): bool
    {
        return class_exists(GeneralNotification::class);
    }

    public static function send(Subscription $subscription, string $scenario, string $message): void
    {
        if (! self::available()) {
            return;
        }

        $subscription->payer?->notify(new GeneralNotification($message, [
            'scenario' => $scenario,
            'channels' => ['database'],
            'meta'     => ['notification_type' => 'subscription', 'subscription_id' => $subscription->getKey()],
        ]));
    }
}

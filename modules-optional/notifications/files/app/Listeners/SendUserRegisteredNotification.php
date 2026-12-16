<?php

declare(strict_types=1);

namespace App\Listeners;

use App\DTO\Notifications\NotificationContext;
use App\Enums\NotificationScenario;
use App\Events\UserRegistered;
use App\Jobs\NotifyParticipantsJob;
use Illuminate\Support\Facades\Bus;

/**
 * Notifications layer: runs the user-registered scenario after the response is sent.
 * Discovered by Laravel (app/Listeners), so it arrives and leaves with the layer.
 */
final class SendUserRegisteredNotification
{
    public function handle(UserRegistered $event): void
    {
        try {
            $context = NotificationContext::fromModel(
                actor: $event->actor,
                entity: $event->user,
                meta: [
                    'notification_type' => 'user',
                ]
            );

            Bus::batch([
                new NotifyParticipantsJob(NotificationScenario::USER_REGISTERED->value, $context),
            ])->dispatchAfterResponse();
        } catch (\Exception $e) {
            log_activity('error', [
                'message' => $e->getMessage(),
                'file'    => __FILE__,
                'line'    => __LINE__,
            ]);
        }
    }
}

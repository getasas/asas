<?php

namespace App\Notifications;

use App\Infrastructure\Push\PushManager;
use App\Infrastructure\Push\PushMessage;
use App\Notifications\Channels\PushChannel;
use App\Traits\NotificationChannelResolver;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class GeneralNotification extends Notification implements ShouldQueue
{
    use NotificationChannelResolver, Queueable;

    /**
     * @param  array<string,mixed>  $payload
     */
    public function __construct(
        private readonly string $message,
        private readonly array $payload = []
    ) {
        $this->afterCommit();
        $this->onQueue(config('notify.queue', 'notifications'));
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        $channels = ! empty($this->payload['channels'])
            ? $this->payload['channels']
            : $this->resolveChannels($notifiable, $this->payload['meta']['notification_type'] ?? null);

        // Push rides along when NOTIFICATIONS_PUSH is on (fcm), also when the payload names its own channels (the
        // option is "notifications reach the phone"). A payload with 'push' => false opts one notification out.
        if (($this->payload['push'] ?? true) !== false && app(PushManager::class)->enabled()) {
            $channels[] = PushChannel::class;
        }

        return $channels;
    }

    public function toPush(object $notifiable): PushMessage
    {
        return new PushMessage(
            (string) ($this->payload['title'] ?? config('app.name')),
            $this->message,
            array_filter(['scenario' => $this->payload['scenario'] ?? null], fn ($v) => $v !== null),
        );
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray($notifiable): array
    {
        return [
            'message' => $this->message,
            'payload' => $this->payload,
        ];
    }
}

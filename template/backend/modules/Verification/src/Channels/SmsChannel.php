<?php

namespace Modules\Verification\Channels;

use Illuminate\Notifications\Notification;

/**
 * Sends a notification's toSms() text to the route registered for this channel
 * (Notification::route(SmsChannel::class, $phone)) through the configured SMS driver.
 * A failure is recorded in sms_deliveries and rethrown so the queued notification retries.
 * The sender is the container binding 'identity.sms', which the identity layer provides.
 */
class SmsChannel
{
    public function __construct(private readonly \Illuminate\Contracts\Container\Container $app) {}

    public function send($notifiable, Notification $notification): void
    {
        if (! method_exists($notification, 'toSms')) {
            return;
        }

        $to = $notifiable->routeNotificationFor(self::class) ?? $notifiable->routeNotificationFor('sms');

        if (! $to) {
            return;
        }

        if (! $this->app->bound('identity.sms')) {
            throw new \RuntimeException('SMS is not available: the identity module is not installed.');
        }

        // The route is the number, or ['number' => ..., 'phone_code' => ...] when the user's country code is known.
        [$number, $phoneCode] = is_array($to) ? [$to['number'] ?? '', $to['phone_code'] ?? null] : [$to, null];

        $result = $this->app->make('identity.sms')->send((string) $number, (string) $notification->toSms($notifiable), $phoneCode === null ? null : (string) $phoneCode);

        if (! $result->ok) {
            throw new \RuntimeException('SMS was not delivered: '.$result->error);
        }
    }
}

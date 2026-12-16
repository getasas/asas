<?php

declare(strict_types=1);

namespace Modules\SocialLogin\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Verification\Channels\SmsChannel;

/**
 * Tells the account's verified email (or phone) that Google or Apple can now sign in to it, so an owner who did
 * not ask can react: a link survives a password change.
 */
class SocialAccountLinkedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param 'mail'|'sms' $channel */
    public function __construct(
        public readonly string $provider,
        public readonly string $channel,
    ) {}

    public function via(object $notifiable): array
    {
        return [$this->channel === 'sms' ? SmsChannel::class : 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('A sign-in method was added to your account'))
            ->line(__(':provider sign-in was linked to your account.', ['provider' => $this->provider]))
            ->line(__('If you did not do this, contact support at once.'));
    }

    public function toSms(object $notifiable): string
    {
        return __(':provider sign-in was linked to your account. If you did not do this, contact support at once.', ['provider' => $this->provider]);
    }
}

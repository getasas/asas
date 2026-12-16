<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Verification\Channels\SmsChannel;

/**
 * Tells the OLD email or phone that it was replaced on the account, so an owner who did not ask can react.
 * It names no new address.
 */
class ContactChangedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param 'email'|'phone' $field  What was changed; also the channel of the old address. */
    public function __construct(public readonly string $field) {}

    public function via(object $notifiable): array
    {
        return [$this->field === 'phone' ? SmsChannel::class : 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Your email was changed'))
            ->line(__('The email on your account was replaced by a new one.'))
            ->line(__('If you did not do this, contact support at once.'));
    }

    public function toSms(object $notifiable): string
    {
        return __('The phone number on your account was replaced by a new one. If you did not do this, contact support at once.');
    }
}

<?php

namespace Modules\Verification\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Verification\Contracts\VerificationNotificationInterface;

class SendEmailVerification extends Notification implements ShouldQueue, VerificationNotificationInterface
{
    use Queueable;

    public function __construct(protected string $code) {}

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Your verification code'))
            ->line(__('Your verification code is: :code', ['code' => $this->code]))
            ->line(__('Please enter it within :minutes minutes.', ['minutes' => config('verification.expires_in_minutes')]));
    }

    public function toSms(object $notifiable): ?string
    {
        return null;
    }

    public function toArray(object $notifiable): array
    {
        return [
            'code' => $this->code,
        ];
    }
}

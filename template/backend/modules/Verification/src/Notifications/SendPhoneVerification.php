<?php

namespace Modules\Verification\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Modules\Verification\Channels\SmsChannel;
use Modules\Verification\Contracts\VerificationNotificationInterface;

class SendPhoneVerification extends Notification implements ShouldQueue, VerificationNotificationInterface
{
    use Queueable;

    public function __construct(protected string $code) {}

    public function via($notifiable): array
    {
        return [SmsChannel::class];
    }

    public function toMail(object $notifiable): ?object
    {
        return null;
    }

    public function toSms(object $notifiable): ?string
    {
        return __('Your verification code is: :code', ['code' => $this->code]);
    }

    public function toArray(object $notifiable): array
    {
        return [
            'code' => $this->code,
        ];
    }
}

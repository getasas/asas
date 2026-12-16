<?php

namespace Modules\Verification\Contracts;

interface VerificationNotificationInterface
{
    public function via(object $notifiable): array;

    public function toArray(object $notifiable): array;

    public function toMail(object $notifiable): ?object;

    public function toSms(object $notifiable): ?string;
}

<?php

namespace Modules\Verification\Resolvers;

use InvalidArgumentException;
use Modules\Verification\Channels\SmsChannel;
use Modules\Verification\Contracts\VerificationNotificationInterface;
use Modules\Verification\Notifications\SendEmailVerification;
use Modules\Verification\Notifications\SendPhoneVerification;

class NotificationResolver
{
    public function resolve(string $type, string $code): VerificationNotificationInterface
    {
        return match ($type) {
            'email' => new SendEmailVerification($code),
            'phone' => new SendPhoneVerification($code),
            default => throw new InvalidArgumentException("Unsupported verification type: $type"),
        };
    }

    public function resolveChannel(string $type): string
    {
        return match ($type) {
            'email' => 'mail',
            'phone' => SmsChannel::class,
            default => 'database',
        };
    }
}

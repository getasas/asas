<?php

declare(strict_types=1);

namespace App\Contracts\Sms;

use App\Infrastructure\Sms\SmsResult;

/**
 * One SMS provider. Add a provider by implementing this and listing the class in config/sms.php.
 */
interface SmsDriver
{
    /**
     * Send one message. Return SmsResult::failed() for a refusal by the provider; throw only for transport errors.
     */
    public function send(string $phone, string $message): SmsResult;
}

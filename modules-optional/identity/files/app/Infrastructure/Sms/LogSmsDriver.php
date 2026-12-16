<?php

declare(strict_types=1);

namespace App\Infrastructure\Sms;

use App\Contracts\Sms\SmsDriver;
use Illuminate\Support\Facades\Log;

/**
 * Writes the message to the Laravel log instead of sending it. Local and testing only: the manager
 * refuses it in production because the message holds the one-time code.
 */
final class LogSmsDriver implements SmsDriver
{
    public function send(string $phone, string $message): SmsResult
    {
        Log::info('SMS (log driver) to '.PhoneMask::mask($phone).': '.$message);

        return SmsResult::sent('log_'.bin2hex(random_bytes(6)));
    }
}

<?php

namespace App\Console\Commands;

use App\Infrastructure\Sms\PhoneMask;
use App\Infrastructure\Sms\PhoneNumber;
use App\Infrastructure\Sms\SmsSender;
use Illuminate\Console\Command;
use Throwable;

class SmsTestCommand extends Command
{
    protected $signature = 'sms:test {phone : Number to send one test message to} {--phone-code= : Country code of the number (like users.phone_code); default SMS_DEFAULT_COUNTRY_CODE}';

    protected $description = 'Send one real test SMS through the active driver (the first live check of a provider)';

    public function handle(SmsSender $sender): int
    {
        $phone     = (string) $this->argument('phone');
        $phoneCode = $this->option('phone-code') ?: null;

        try {
            $result = $sender->send($phone, 'Test message from '.config('app.name'), $phoneCode);
        } catch (Throwable $e) {
            $this->error('Not sent: '.$e->getMessage());

            return self::FAILURE;
        }

        if (! $result->ok) {
            $this->error('Refused: '.$result->error);

            return self::FAILURE;
        }

        $this->info('Sent to '.PhoneMask::mask(PhoneNumber::international($phone, $phoneCode)).' (provider id: '.($result->messageId ?? 'none').').');

        return self::SUCCESS;
    }
}

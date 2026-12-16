<?php

declare(strict_types=1);

namespace App\Infrastructure\Sms;

use App\Models\SmsDelivery;
use Throwable;

/**
 * The one entry point for sending an SMS: builds the international number ("+<country><number>", from the user's
 * phone_code when given), picks the driver, records the delivery, never logs the full number.
 */
class SmsSender
{
    public function __construct(private readonly SmsManager $manager) {}

    /**
     * @throws Throwable the driver's or manager's error, after it was recorded (so a queued job can retry)
     */
    public function send(string $phone, string $message, ?string $phoneCode = null): SmsResult
    {
        $phone  = PhoneNumber::international($phone, $phoneCode);
        $driver = $this->manager->driverName();

        try {
            $result = $this->manager->driver()->send($phone, $message);
        } catch (Throwable $e) {
            $this->record($driver, $phone, 'failed', null, $e->getMessage());

            throw $e;
        }

        $this->record($driver, $phone, $result->ok ? 'sent' : 'failed', $result->messageId, $result->error);

        return $result;
    }

    private function record(string $driver, string $phone, string $status, ?string $messageId, ?string $error): void
    {
        SmsDelivery::query()->create([
            'driver'      => $driver,
            'phone'       => PhoneMask::mask($phone),
            'status'      => $status,
            'provider_id' => $messageId,
            'error'       => $error === null ? null : mb_substr($error, 0, 1000),
        ]);
    }
}

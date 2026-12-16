<?php

declare(strict_types=1);

namespace App\Infrastructure\Sms;

use App\Contracts\Sms\SmsDriver;
use PHPUnit\Framework\Assert;

/**
 * Records messages for tests, like Mail::fake(). Get it with app(SmsManager::class)->fake().
 */
final class FakeSmsDriver implements SmsDriver
{
    /** @var array<int, array{phone: string, message: string}> */
    public array $sent = [];

    public ?string $failWith = null;

    public function send(string $phone, string $message): SmsResult
    {
        if ($this->failWith !== null) {
            return SmsResult::failed($this->failWith);
        }

        $this->sent[] = ['phone' => $phone, 'message' => $message];

        return SmsResult::sent('fake_'.count($this->sent));
    }

    public function last(): ?array
    {
        return $this->sent === [] ? null : $this->sent[array_key_last($this->sent)];
    }

    public function assertSentTo(string $phone, ?string $contains = null): void
    {
        $match = array_filter($this->sent, fn (array $s) => $s['phone'] === $phone
            && ($contains === null || str_contains($s['message'], $contains)));

        Assert::assertNotEmpty($match, "No SMS was sent to {$phone}.");
    }

    public function assertNothingSent(): void
    {
        Assert::assertSame([], $this->sent, 'SMS messages were sent.');
    }
}

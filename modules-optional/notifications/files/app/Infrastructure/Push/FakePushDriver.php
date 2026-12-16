<?php

declare(strict_types=1);

namespace App\Infrastructure\Push;

use App\Contracts\Push\PushDriver;
use PHPUnit\Framework\Assert;

/**
 * Records messages for tests, like Mail::fake(). Get it with app(PushManager::class)->fake().
 */
final class FakePushDriver implements PushDriver
{
    /** @var array<int, array{token: string, message: PushMessage}> */
    public array $sent = [];

    /** Set to make every send answer with this result (for example PushResult::invalidToken('gone')). */
    public ?PushResult $answer = null;

    public function send(string $token, PushMessage $message, bool $validateOnly = false): PushResult
    {
        if ($this->answer !== null) {
            return $this->answer;
        }

        $this->sent[] = ['token' => $token, 'message' => $message];

        return PushResult::sent('fake_'.count($this->sent));
    }

    public function assertSentTo(string $token, ?string $contains = null): void
    {
        $match = array_filter($this->sent, fn (array $s) => $s['token'] === $token
            && ($contains === null || str_contains($s['message']->body, $contains)));

        Assert::assertNotEmpty($match, "No push was sent to {$token}.");
    }

    public function assertNothingSent(): void
    {
        Assert::assertSame([], $this->sent, 'Push messages were sent.');
    }
}

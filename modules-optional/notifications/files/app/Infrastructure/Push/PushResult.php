<?php

declare(strict_types=1);

namespace App\Infrastructure\Push;

/**
 * What the provider said about one token.
 *
 * `invalidToken` is true only when the provider named the token as gone (FCM `UNREGISTERED`): the one case
 * that justifies deleting the device. `retryable` marks throttling and provider outages (429, 5xx).
 */
final readonly class PushResult
{
    private function __construct(
        public bool $ok,
        public ?string $messageId = null,
        public ?string $error = null,
        public bool $invalidToken = false,
        public bool $retryable = false,
    ) {}

    public static function sent(?string $messageId = null): self
    {
        return new self(true, $messageId);
    }

    public static function failed(string $error): self
    {
        return new self(false, null, $error);
    }

    public static function retry(string $error): self
    {
        return new self(false, null, $error, false, true);
    }

    public static function invalidToken(string $error): self
    {
        return new self(false, null, $error, true);
    }
}

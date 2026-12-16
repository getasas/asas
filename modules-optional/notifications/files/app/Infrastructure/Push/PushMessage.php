<?php

declare(strict_types=1);

namespace App\Infrastructure\Push;

final readonly class PushMessage
{
    /** @param array<string, scalar|null> $data custom key/value pairs for the app (sent as strings) */
    public function __construct(
        public string $title,
        public string $body,
        public array $data = [],
    ) {}
}

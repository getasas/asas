<?php

declare(strict_types=1);

namespace Modules\Payments\Support;

use Modules\Payments\Enums\PaymentStatus;

/**
 * A webhook whose signature has already been verified by the driver.
 * `status` is only a hint: for drivers that support it, the service re-fetches the real status.
 */
final class WebhookEvent
{
    /** @param array<string, mixed> $payload */
    public function __construct(
        public readonly string $eventId,
        public readonly ?string $type,
        public readonly ?string $gatewayReference,
        public readonly ?PaymentStatus $status,
        public readonly array $payload,
        /** The card a paid event hands over, for a driver whose webhook body is trusted (the stub); real gateways hand it over on fetchStatus. */
        public readonly ?CardData $card = null,
    ) {}
}

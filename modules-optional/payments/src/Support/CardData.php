<?php

declare(strict_types=1);

namespace Modules\Payments\Support;

/**
 * What a driver learned about the card a payment was made with, to be saved for later charges. Only the gateway's
 * token (and the gateway's customer id where it needs one) plus what the customer may see: brand, last four digits,
 * expiry. Never a card number, never a security code.
 */
final class CardData
{
    /**
     * @param  string|null  $customerRef  the gateway's customer id, when charging the token needs it (Tap)
     * @param  array<string, string>  $extra  small gateway-specific ids needed to charge again (for example Tap's payment agreement)
     */
    public function __construct(
        public readonly string $token,
        public readonly ?string $brand = null,
        public readonly ?string $last4 = null,
        public readonly ?int $expMonth = null,
        public readonly ?int $expYear = null,
        public readonly ?string $customerRef = null,
        public readonly array $extra = [],
    ) {}
}

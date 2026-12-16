<?php

declare(strict_types=1);

namespace Modules\Payments\Support;

/**
 * A charge read from the gateway's own API (never from a webhook body): its id, the reference we gave it, where the
 * customer pays it, its status and amount, and the split the gateway reports. Built by a driver (Contracts\FindsCharges).
 */
final class FoundCharge
{
    /**
     * @param  string|null  $reference  our reference as the gateway stored it (Tap: reference.transaction); null when it has none
     * @param  array<string, int>|null  $destinations  destination => minor units as the gateway reports them; null when it does not say
     */
    public function __construct(
        public readonly string $gatewayReference,
        public readonly ?string $reference,
        public readonly ?string $redirectUrl,
        public readonly PaymentResult $result,
        public readonly ?array $destinations = null,
    ) {}
}

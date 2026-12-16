<?php

declare(strict_types=1);

namespace Modules\Payments\Contracts;

use Modules\Payments\Exceptions\GatewayError;
use Modules\Payments\Models\Payment;
use Modules\Payments\Support\FoundCharge;

/**
 * Optional: a driver that can look a charge up by our reference and by its own id. Used to settle a payment whose
 * create call got no answer (`meta.create_in_doubt`): the gateway may have made the charge, and only its API can say.
 * Kept out of GatewayDriver so drivers written in a project keep working; a driver without it leaves such payments
 * pending for a person to check in the gateway dashboard.
 */
interface FindsCharges
{
    /**
     * The charges the gateway holds under `$payment->reference`, newest first; [] when it has none (yet).
     *
     * @return list<FoundCharge>
     *
     * @throws GatewayError when the gateway does not answer
     */
    public function findByReference(Payment $payment): array;

    /**
     * One charge by the gateway's id (taken from a verified webhook), read through the authenticated API. Null when
     * the gateway has no such charge.
     *
     * @throws GatewayError when the gateway does not answer
     */
    public function findCharge(string $gatewayReference): ?FoundCharge;
}

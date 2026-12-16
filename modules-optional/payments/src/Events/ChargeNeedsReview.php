<?php

declare(strict_types=1);

namespace Modules\Payments\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Modules\Payments\Models\Payment;

/**
 * A charge the gateway holds under a payment's reference that the payment cannot take: a second charge for the same
 * reference, or one whose amount, currency or split is not the payment's. Nothing is attached or refunded
 * automatically; a person checks it in the gateway dashboard (and refunds it there if the customer paid it).
 * `reason`: extra_charge | mismatch. Kept on the payment as `meta.charges_to_review`.
 */
final class ChargeNeedsReview implements ShouldDispatchAfterCommit
{
    public function __construct(public readonly Payment $payment, public readonly string $gatewayReference, public readonly string $reason) {}
}

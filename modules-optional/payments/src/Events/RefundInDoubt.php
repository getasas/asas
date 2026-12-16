<?php

declare(strict_types=1);

namespace Modules\Payments\Events;

use Modules\Payments\Models\PaymentRefund;

/**
 * A refund was sent and no clear answer came back (timeout or 5xx). It stays pending; payments:resolve-refund
 * asks the gateway and settles it. Listen to alert someone; never retry the refund blindly.
 */
final class RefundInDoubt
{
    public function __construct(public readonly PaymentRefund $refund, public readonly string $error) {}
}

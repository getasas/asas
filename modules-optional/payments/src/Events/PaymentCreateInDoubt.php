<?php

declare(strict_types=1);

namespace Modules\Payments\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Modules\Payments\Models\Payment;

/**
 * Fired once, when starting a payment got no answer from the gateway (timeout, 5xx) and the payment was kept in doubt
 * (`Payment::isInDoubt()`). The gateway may have made the charge. A webhook, `payments:reconcile` or the same reference
 * again settles it through the gateway's API; a driver that cannot look charges up needs a person. Alert on it.
 */
final class PaymentCreateInDoubt implements ShouldDispatchAfterCommit
{
    public function __construct(public readonly Payment $payment) {}
}

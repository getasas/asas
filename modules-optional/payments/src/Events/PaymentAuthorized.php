<?php

declare(strict_types=1);

namespace Modules\Payments\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Modules\Payments\Models\Payment;

/**
 * Fired once, when a payment first becomes authorized (money held, not taken: `payments.capture=manual`), after the
 * surrounding transaction commits. It is not "paid": `PaymentPaid` fires later, on capture.
 */
final class PaymentAuthorized implements ShouldDispatchAfterCommit
{
    public function __construct(public readonly Payment $payment) {}
}

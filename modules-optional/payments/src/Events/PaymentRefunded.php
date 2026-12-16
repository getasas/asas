<?php

declare(strict_types=1);

namespace Modules\Payments\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Modules\Payments\Models\Payment;
use Modules\Payments\Models\PaymentRefund;

/**
 * Fired once per succeeded refund (ours or one seen at the gateway), after the transaction commits.
 * `$payment->refunded_amount` is the new total; `$refund->amount` is this refund. Key listeners on `refund:{reference}`.
 */
final class PaymentRefunded implements ShouldDispatchAfterCommit
{
    public function __construct(public readonly Payment $payment, public readonly PaymentRefund $refund) {}
}

<?php

declare(strict_types=1);

namespace Modules\Payments\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Modules\Payments\Models\Payment;

/** Fired once, when a payment first becomes failed, after the surrounding transaction commits. */
final class PaymentFailed implements ShouldDispatchAfterCommit
{
    public function __construct(public readonly Payment $payment) {}
}

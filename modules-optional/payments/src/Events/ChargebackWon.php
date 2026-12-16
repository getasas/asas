<?php

declare(strict_types=1);

namespace Modules\Payments\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Modules\Payments\Models\Payment;
use Modules\Payments\Models\PaymentChargeback;

/** The platform won a dispute it had lost: the chargeback is posted back (fired once, after commit). */
final class ChargebackWon implements ShouldDispatchAfterCommit
{
    public function __construct(public readonly Payment $payment, public readonly PaymentChargeback $chargeback) {}
}

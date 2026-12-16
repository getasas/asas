<?php

declare(strict_types=1);

namespace Modules\Payments\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Modules\Payments\Models\Payment;
use Modules\Payments\Models\PaymentChargeback;

/** An admin recorded a chargeback the platform lost (fired once, after commit). Each destination's share is now its debt. */
final class ChargebackRecorded implements ShouldDispatchAfterCommit
{
    public function __construct(public readonly Payment $payment, public readonly PaymentChargeback $chargeback) {}
}

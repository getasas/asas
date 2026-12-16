<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Contracts;

use App\Models\User;
use Modules\Subscriptions\Models\SubscriptionPeriod;

/**
 * Lets another module take a code the payer types when a period is paid (the coupons module). The default binding
 * (`NoPeriodCode`) refuses every code; without a code only release() is ever called, and it does nothing.
 *
 * A code is for the period being paid by hand: an automatic charge never carries one.
 */
interface PeriodCode
{
    /**
     * Refuse here when no code can be taken at all, before anything is written.
     *
     * @throws \App\Core\Exceptions\DomainException
     */
    public function assertAccepted(): void;

    /**
     * Take the code for this period. Called inside the transaction that opens the period, with the period at its full
     * price and the reference of the payment about to be made.
     *
     * @return int what comes off the price before VAT, in minor units, less than the price
     *
     * @throws \App\Core\Exceptions\DomainException when the code cannot be used
     */
    public function apply(User $payer, string $code, SubscriptionPeriod $period): int;

    /** Whether the period already carries this code (asked again while its payment is open). */
    public function holds(SubscriptionPeriod $period, string $code): bool;

    /** Give back whatever the period holds (a new attempt, or the period is removed). Safe to call with nothing held. */
    public function release(SubscriptionPeriod $period): void;
}

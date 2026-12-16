<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Links;

use App\Support\Money;
use Modules\Bookings\Contracts\BookingCommission;
use Modules\Bookings\Support\ConfigCommission;
use Modules\Ledger\Support\Rounding;
use Modules\Providers\Models\Provider;
use Modules\Subscriptions\Enums\SubscriptionStatus;
use Modules\Subscriptions\Models\Subscription;

/**
 * The provider's plan percent when it has an entitled subscription whose plan sets one; else the bookings default.
 * Trialing and active count (lead question 1: the discount applies during a trial); past due and cancelled-to-the-end do
 * not get the plan's rate once the period is unpaid (past due), while a cancelled one keeps it to the end of what it paid.
 */
final class PlanCommission implements BookingCommission
{
    public function platformPart(Provider $provider, Money $net, Money $total): Money
    {
        $percent = Subscription::query()->where('subscriber_type', $provider->getMorphClass())->where('subscriber_id', $provider->getKey())
            ->whereIn('status', [SubscriptionStatus::Trialing->value, SubscriptionStatus::Active->value, SubscriptionStatus::Cancelled->value])
            ->whereNotNull('commission_percent')->latest('id')->get()->first(fn (Subscription $s) => $s->isEntitled())?->commission_percent;

        if ($percent === null) {
            return (new ConfigCommission)->platformPart($provider, $net, $total);
        }

        return Money::ofMinor(min(Rounding::percentOf($net->minor, (string) $percent), $net->minor), $net->currency);
    }
}

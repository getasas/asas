<?php

declare(strict_types=1);

namespace Modules\Coupons\Links;

use Modules\Coupons\Models\CouponRedemption;
use Modules\Coupons\Services\CouponCheckout;
use Modules\Subscriptions\Events\SubscriptionCancelled;
use Modules\Subscriptions\Events\SubscriptionExpired;
use Modules\Subscriptions\Models\SubscriptionPeriod;

/**
 * A subscription that ends for good gives back the uses of periods never paid for. A cancelled one that still has a
 * paid (or trial) period can be resumed, so it keeps them until it expires.
 */
final class FollowSubscription
{
    public function __construct(private readonly CouponCheckout $checkout) {}

    public function handle(SubscriptionExpired|SubscriptionCancelled $event): void
    {
        $subscription = $event->subscription;

        if ($event instanceof SubscriptionCancelled && $subscription->current_period_end !== null) {
            return;
        }

        $periods = SubscriptionPeriod::query()->where('subscription_id', $subscription->getKey())->where('status', '!=', SubscriptionPeriod::PAID)->pluck('id');

        CouponRedemption::query()->where('order_type', SubscriptionCode::ORDER)->whereIn('order_id', $periods)
            ->whereNull('released_at')->whereNull('confirmed_at')->get()
            ->each(fn (CouponRedemption $use) => $this->checkout->release($use, 'subscription_ended'));
    }
}

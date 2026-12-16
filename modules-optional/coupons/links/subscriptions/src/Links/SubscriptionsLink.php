<?php

declare(strict_types=1);

namespace Modules\Coupons\Links;

use Illuminate\Support\Facades\Event;
use Modules\Coupons\Support\CouponTargets;
use Modules\Payments\Events\PaymentFailed;
use Modules\Payments\Events\PaymentPaid;
use Modules\Payments\Events\PaymentRefunded;
use Modules\Subscriptions\Contracts\PeriodCode;
use Modules\Subscriptions\Events\SubscriptionCancelled;
use Modules\Subscriptions\Events\SubscriptionExpired;

/**
 * coupons + subscriptions link. Copied in only when both modules are installed; CouponsServiceProvider calls register()
 * when this class exists. It takes the code typed when a period is paid and follows that payment.
 */
final class SubscriptionsLink
{
    public static function register(): void
    {
        app()->bind(PeriodCode::class, SubscriptionCode::class);
        app(CouponTargets::class)->register('subscriptions');

        Event::listen([PaymentPaid::class, PaymentFailed::class, PaymentRefunded::class], FollowSubscriptionPayment::class);
        Event::listen([SubscriptionExpired::class, SubscriptionCancelled::class], FollowSubscription::class);
    }
}

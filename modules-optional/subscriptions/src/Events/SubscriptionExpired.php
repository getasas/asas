<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Modules\Subscriptions\Models\Subscription;

/** SubscriptionExpired: the subscription is over (a cancelled one reached its end, the grace ran out, or the first payment never came). Fired once, after commit. A stable contract. */
final class SubscriptionExpired implements ShouldDispatchAfterCommit
{
    public function __construct(public readonly Subscription $subscription) {}
}

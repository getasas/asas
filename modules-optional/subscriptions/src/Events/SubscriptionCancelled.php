<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Modules\Subscriptions\Models\Subscription;

/** SubscriptionCancelled: cancelled by the subscriber or an admin; access runs to the end of the paid period. Fired once, after commit. A stable contract. */
final class SubscriptionCancelled implements ShouldDispatchAfterCommit
{
    public function __construct(public readonly Subscription $subscription) {}
}

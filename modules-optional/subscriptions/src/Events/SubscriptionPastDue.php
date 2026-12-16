<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Modules\Subscriptions\Models\Subscription;

/** SubscriptionPastDue: a period ended unpaid, the grace days began. Fired once per time it becomes past due, after commit. A stable contract. */
final class SubscriptionPastDue implements ShouldDispatchAfterCommit
{
    public function __construct(public readonly Subscription $subscription) {}
}

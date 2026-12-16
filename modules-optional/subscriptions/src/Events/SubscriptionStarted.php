<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Modules\Subscriptions\Models\Subscription;

/** SubscriptionStarted: a trial began, or the first period was paid. Fired once, after the surrounding transaction commits. A stable contract: other modules listen to it. */
final class SubscriptionStarted implements ShouldDispatchAfterCommit
{
    public function __construct(public readonly Subscription $subscription) {}
}

<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Modules\Subscriptions\Models\Subscription;

/** SubscriptionRenewed: a later period was paid (the first paid period after a trial counts too). Fired once, after commit. A stable contract. */
final class SubscriptionRenewed implements ShouldDispatchAfterCommit
{
    public function __construct(public readonly Subscription $subscription) {}
}

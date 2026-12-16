<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Listeners;

use Illuminate\Contracts\Events\Dispatcher;
use Modules\Subscriptions\Events\SubscriptionCancelled;
use Modules\Subscriptions\Events\SubscriptionExpired;
use Modules\Subscriptions\Events\SubscriptionPastDue;
use Modules\Subscriptions\Events\SubscriptionRenewed;
use Modules\Subscriptions\Events\SubscriptionStarted;
use Modules\Subscriptions\Support\Notices;

/** Inbox notices to the paying user when notifications is installed (nothing happens without it). */
class NotifyAboutSubscription
{
    public function subscribe(Dispatcher $events): void
    {
        if (! Notices::available()) {
            return;
        }

        $events->listen(SubscriptionStarted::class, fn (SubscriptionStarted $e) => Notices::send($e->subscription, 'subscription_started', __('Your subscription is on.')));
        $events->listen(SubscriptionRenewed::class, fn (SubscriptionRenewed $e) => Notices::send($e->subscription, 'subscription_renewed', __('Your subscription was renewed.')));
        $events->listen(SubscriptionPastDue::class, fn (SubscriptionPastDue $e) => Notices::send($e->subscription, 'subscription_past_due', __('Your subscription payment is due. Pay to keep your plan.')));
        $events->listen(SubscriptionCancelled::class, fn (SubscriptionCancelled $e) => Notices::send($e->subscription, 'subscription_cancelled', __('Your subscription was cancelled. It runs to the end of the paid period.')));
        $events->listen(SubscriptionExpired::class, fn (SubscriptionExpired $e) => Notices::send($e->subscription, 'subscription_expired', __('Your subscription has ended.')));
    }
}

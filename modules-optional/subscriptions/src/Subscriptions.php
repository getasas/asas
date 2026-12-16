<?php

declare(strict_types=1);

namespace Modules\Subscriptions;

use Illuminate\Database\Eloquent\Model;
use Modules\Subscriptions\Enums\SubscriptionStatus;
use Modules\Subscriptions\Models\Subscription;

/**
 * What other modules and the app ask about a subscriber: its current plan benefits.
 *
 *   Subscriptions::allows($provider, 'priority')    a boolean feature (a missing key is denied)
 *   Subscriptions::limit($provider, 'max_staff')    a number, or null when the plan has none (no limit set)
 *   Subscriptions::current($provider)               the entitled subscription or null
 *
 * The features are the snapshot kept on the subscription, so a plan edit never changes a running subscriber.
 */
final class Subscriptions
{
    public static function current(Model $subscriber): ?Subscription
    {
        return Subscription::query()->where('subscriber_type', $subscriber->getMorphClass())->where('subscriber_id', $subscriber->getKey())
            ->whereIn('status', [SubscriptionStatus::Trialing->value, SubscriptionStatus::Active->value, SubscriptionStatus::PastDue->value, SubscriptionStatus::Cancelled->value])
            ->latest('id')->get()->first(fn (Subscription $s) => $s->isEntitled());
    }

    public static function allows(Model $subscriber, string $feature): bool
    {
        return ((self::current($subscriber)?->features ?? [])[$feature] ?? null) === true;
    }

    public static function limit(Model $subscriber, string $feature): int|float|null
    {
        $value = (self::current($subscriber)?->features ?? [])[$feature] ?? null;

        return is_int($value) || is_float($value) ? $value : null;
    }
}

<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Enums;

/**
 * The one state machine of a subscription. A move not listed in `next` is refused with 409.
 *
 *   pending    the first payment is not done yet (no access)
 *   trialing   free trial, no payment taken
 *   active     paid up to current_period_end (a renewal is active to active)
 *   past_due   the period ended unpaid; access continues during the grace days
 *   cancelled  the subscriber cancelled; access runs to current_period_end, then it expires (resume until then)
 *   expired    over (final)
 */
enum SubscriptionStatus: string
{
    case Pending   = 'pending';
    case Trialing  = 'trialing';
    case Active    = 'active';
    case PastDue   = 'past_due';
    case Cancelled = 'cancelled';
    case Expired   = 'expired';

    /** @return list<self> */
    public function next(): array
    {
        return match ($this) {
            self::Pending   => [self::Active, self::Expired],
            self::Trialing  => [self::Active, self::PastDue, self::Cancelled],
            self::Active    => [self::Active, self::PastDue, self::Cancelled],
            self::PastDue   => [self::Active, self::Cancelled, self::Expired],
            self::Cancelled => [self::Trialing, self::Active, self::Expired],
            self::Expired   => [],
        };
    }

    public function canMoveTo(self $to): bool
    {
        return in_array($to, $this->next(), true);
    }

    /** Statuses that still hold the subscriber's place (one of these per subscriber). @return list<string> */
    public static function liveValues(): array
    {
        return array_map(fn (self $s) => $s->value, [self::Pending, self::Trialing, self::Active, self::PastDue, self::Cancelled]);
    }

    /** The status in words, in the request's language, for sentences; the API keeps storing and returning `value`. */
    public function label(): string
    {
        return match ($this) {
            self::Pending   => __('awaiting payment'),
            self::Trialing  => __('in free trial'),
            self::Active    => __('active'),
            self::PastDue   => __('past due'),
            self::Cancelled => __('cancelled'),
            self::Expired   => __('expired'),
        };
    }
}

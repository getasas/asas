<?php

declare(strict_types=1);

namespace Modules\Bookings\Enums;

/**
 * The one state machine of a booking. A move not listed in `canMoveTo` is refused with 409.
 *
 *   awaiting_payment  online only: the slot is held while the customer pays (hold_expires_at)
 *   requested         waits for the provider (or is accepted at once with accept=auto)
 *   accepted          the provider confirmed
 *   started           the customer arrived and the service began
 *   completed         done
 *   rejected          the provider declined a requested booking
 *   cancelled         cancelled by the customer, provider, admin or the system (an expired hold)
 *   no_show           the customer did not come (only after the start time)
 */
enum BookingStatus: string
{
    case AwaitingPayment = 'awaiting_payment';
    case Requested       = 'requested';
    case Accepted        = 'accepted';
    case Started         = 'started';
    case Completed       = 'completed';
    case Rejected        = 'rejected';
    case Cancelled       = 'cancelled';
    case NoShow          = 'no_show';

    /** @return list<self> */
    public function next(): array
    {
        return match ($this) {
            self::AwaitingPayment => [self::Requested, self::Cancelled],
            self::Requested       => [self::Accepted, self::Rejected, self::Cancelled],
            self::Accepted        => [self::Started, self::Cancelled, self::NoShow],
            self::Started         => [self::Completed],
            default               => [],
        };
    }

    public function canMoveTo(self $to): bool
    {
        return in_array($to, $this->next(), true);
    }

    /** A booking in one of these statuses takes its slot (hold, request, accepted, in progress). */
    public function isLive(): bool
    {
        return in_array($this, self::live(), true);
    }

    /** @return list<self> */
    public static function live(): array
    {
        return [self::AwaitingPayment, self::Requested, self::Accepted, self::Started];
    }

    /** @return list<string> */
    public static function liveValues(): array
    {
        return array_map(fn (self $s) => $s->value, self::live());
    }

    public function isFinal(): bool
    {
        return $this->next() === [];
    }

    /** The status in words, in the request's language, for sentences; the API keeps storing and returning `value`. */
    public function label(): string
    {
        return match ($this) {
            self::AwaitingPayment => __('awaiting payment'),
            self::Requested       => __('awaiting acceptance'),
            self::Accepted        => __('accepted'),
            self::Started         => __('in progress'),
            self::Completed       => __('completed'),
            self::Rejected        => __('rejected'),
            self::Cancelled       => __('cancelled'),
            self::NoShow          => __('no-show'),
        };
    }
}

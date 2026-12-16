<?php

declare(strict_types=1);

namespace Modules\Payments\Enums;

enum PaymentStatus: string
{
    case Pending           = 'pending';
    case Authorized        = 'authorized'; // manual capture: the money is held, not taken; never treat it as paid
    case Paid              = 'paid';
    case Failed            = 'failed';
    case Voided            = 'voided';     // an authorization released without capture
    case PartiallyRefunded = 'partially_refunded';
    case Refunded          = 'refunded';

    /**
     * Allowed moves. Anything else is ignored, so a late or replayed message cannot rewind a payment.
     * The two refund statuses are set from the refunded amount (PaymentService), never from a gateway status alone.
     */
    public function canMoveTo(self $next): bool
    {
        return match ($this) {
            self::Pending           => in_array($next, [self::Authorized, self::Paid, self::Failed], true),
            self::Authorized        => in_array($next, [self::Paid, self::Voided, self::Failed], true),
            self::Paid              => in_array($next, [self::PartiallyRefunded, self::Refunded], true),
            self::PartiallyRefunded => $next === self::Refunded,
            default                 => false,
        };
    }

    /** Money was taken and part of it may still be refunded. */
    public function isRefundable(): bool
    {
        return $this === self::Paid || $this === self::PartiallyRefunded;
    }
}

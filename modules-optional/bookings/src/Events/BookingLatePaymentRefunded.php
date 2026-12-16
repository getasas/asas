<?php

declare(strict_types=1);

namespace Modules\Bookings\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Modules\Bookings\Models\Booking;

/** BookingLatePaymentRefunded: the payment of a booking the system cancelled (payment_expired) succeeded later and cannot restore it (option late-payment=refund, slot taken, time passed, provider not active, or the customer booked again): the money is given back. Fired once, after the decision commits; the refund itself is retried by bookings:sync-payments. */
final class BookingLatePaymentRefunded implements ShouldDispatchAfterCommit
{
    public function __construct(public readonly Booking $booking) {}
}

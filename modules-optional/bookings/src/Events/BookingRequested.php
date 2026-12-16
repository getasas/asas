<?php

declare(strict_types=1);

namespace Modules\Bookings\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Modules\Bookings\Models\Booking;

/** BookingRequested: the booking became requested: for an online booking after its payment was authorized or paid, not at creation. Fired once, after the surrounding transaction commits. A stable contract: other modules listen to it. */
final class BookingRequested implements ShouldDispatchAfterCommit
{
    public function __construct(public readonly Booking $booking) {}
}

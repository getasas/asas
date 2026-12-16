<?php

declare(strict_types=1);

namespace Modules\Bookings\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Modules\Bookings\Models\Booking;

/** BookingRejected: the provider declined a requested booking (reason on the model). Fired once, after the surrounding transaction commits. A stable contract: other modules listen to it. */
final class BookingRejected implements ShouldDispatchAfterCommit
{
    public function __construct(public readonly Booking $booking) {}
}

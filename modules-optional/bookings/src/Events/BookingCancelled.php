<?php

declare(strict_types=1);

namespace Modules\Bookings\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Modules\Bookings\Models\Booking;

/** BookingCancelled: cancelled by the customer, provider, admin or system (cancelled_by and reason on the model); also an expired hold. Fired once, after the surrounding transaction commits. A stable contract: other modules listen to it. */
final class BookingCancelled implements ShouldDispatchAfterCommit
{
    public function __construct(public readonly Booking $booking) {}
}

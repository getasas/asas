<?php

declare(strict_types=1);

namespace Modules\Bookings\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Modules\Bookings\Models\Booking;

/** BookingStarted: the service began. Fired once, after the surrounding transaction commits. A stable contract: other modules listen to it. */
final class BookingStarted implements ShouldDispatchAfterCommit
{
    public function __construct(public readonly Booking $booking) {}
}

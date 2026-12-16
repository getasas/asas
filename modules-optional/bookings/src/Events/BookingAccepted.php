<?php

declare(strict_types=1);

namespace Modules\Bookings\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Modules\Bookings\Models\Booking;

/** BookingAccepted: the provider accepted it (also with accept=auto, right after Requested). Fired once, after the surrounding transaction commits. A stable contract: other modules listen to it. */
final class BookingAccepted implements ShouldDispatchAfterCommit
{
    public function __construct(public readonly Booking $booking) {}
}

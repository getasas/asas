<?php

declare(strict_types=1);

namespace Modules\Bookings\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Modules\Bookings\Models\Booking;

/** BookingRestored: a booking the system cancelled because its payment did not arrive in time came back when the payment succeeded later (option late-payment=restore, its slot still free). It is requested again (accepted next with accept=auto). Fired once, after the surrounding transaction commits. A stable contract: other modules listen to it (offers takes its use back). */
final class BookingRestored implements ShouldDispatchAfterCommit
{
    public function __construct(public readonly Booking $booking) {}
}

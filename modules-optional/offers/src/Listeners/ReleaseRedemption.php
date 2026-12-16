<?php

declare(strict_types=1);

namespace Modules\Offers\Listeners;

use Modules\Bookings\Events\BookingCancelled;
use Modules\Bookings\Events\BookingRejected;
use Modules\Offers\Models\OfferRedemption;

/**
 * A cancelled booking (also an expired or failed payment hold) or a rejected one gives its use back. A no-show and a
 * completed booking keep it. Idempotent: only rows still open are touched, so a replayed event releases nothing twice.
 */
final class ReleaseRedemption
{
    public function handle(BookingCancelled|BookingRejected $event): void
    {
        OfferRedemption::query()->where('booking_id', $event->booking->getKey())->whereNull('released_at')->update(['released_at' => now()]);
    }
}

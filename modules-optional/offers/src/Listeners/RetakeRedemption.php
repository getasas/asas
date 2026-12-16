<?php

declare(strict_types=1);

namespace Modules\Offers\Listeners;

use Modules\Bookings\Events\BookingRestored;
use Modules\Offers\Models\OfferRedemption;

/**
 * A booking the system cancelled for want of payment came back because its payment arrived late (bookings option
 * late-payment=restore): it keeps the discounted price the customer paid, so it takes its use back. Not checked against
 * the offer's limit again (council 2026-12-13-late-payment): a limited offer can end one use over its limit. Idempotent.
 */
final class RetakeRedemption
{
    public function handle(BookingRestored $event): void
    {
        OfferRedemption::query()->where('booking_id', $event->booking->getKey())->whereNotNull('released_at')->update(['released_at' => null]);
    }
}

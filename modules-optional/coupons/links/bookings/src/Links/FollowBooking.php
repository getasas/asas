<?php

declare(strict_types=1);

namespace Modules\Coupons\Links;

use Modules\Bookings\Events\BookingCancelled;
use Modules\Bookings\Events\BookingCompleted;
use Modules\Bookings\Events\BookingRejected;
use Modules\Bookings\Events\BookingRestored;
use Modules\Bookings\Models\Booking;
use Modules\Coupons\Models\CouponRedemption;
use Modules\Coupons\Services\CouponCheckout;

/**
 * What a booking's life does to the use it holds: cancelled (also an expired or failed payment hold) or rejected gives
 * it back; a late payment that restores the booking takes it again; completed (and no-show) keep it. A repeated event
 * changes nothing.
 */
final class FollowBooking
{
    public function __construct(private readonly CouponCheckout $checkout) {}

    public function release(BookingCancelled|BookingRejected $event): void
    {
        if ($use = $this->use($event->booking)) {
            $this->checkout->release($use, $event instanceof BookingRejected ? 'booking_rejected' : 'booking_cancelled');
        }
    }

    public function retake(BookingRestored $event): void
    {
        if ($use = $this->use($event->booking)) {
            $this->checkout->retake($use);
        }
    }

    public function confirm(BookingCompleted $event): void
    {
        if ($use = $this->use($event->booking)) {
            $this->checkout->confirm($use);
        }
    }

    private function use(Booking $booking): ?CouponRedemption
    {
        return $this->checkout->latest($booking->getMorphClass(), (int) $booking->getKey());
    }
}

<?php

declare(strict_types=1);

namespace Modules\Reviews\Links;

use Modules\Bookings\Enums\BookingStatus;
use Modules\Bookings\Models\Booking;
use Modules\Reviews\Contracts\ReviewSource;

/**
 * Link reviews + bookings (owned by reviews, copied in when both are installed): a completed booking can be reviewed,
 * once, by its customer, and the review is of the booking's provider.
 */
final class BookingReviewSource implements ReviewSource
{
    public function alias(): string
    {
        return 'booking';
    }

    public function find(int $id): ?array
    {
        $booking = Booking::query()->find($id);

        if ($booking === null) {
            return null;
        }

        return [
            'author_id'       => (int) $booking->customer_id,
            'reviewable_type' => 'provider',
            'reviewable_id'   => (int) $booking->provider_id,
            'completed_at'    => $booking->status === BookingStatus::Completed ? $booking->completed_at : null,
        ];
    }
}

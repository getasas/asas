<?php

declare(strict_types=1);

namespace Modules\Reviews\Listeners;

use App\Notifications\GeneralNotification;
use Illuminate\Contracts\Events\Dispatcher;
use Modules\Bookings\Events\BookingCompleted;

/**
 * Link reviews + bookings: when a booking is completed the customer gets an inbox notification asking for a review
 * (option ask-after-booking, default on). Nothing happens without the notifications module.
 */
class AskForReview
{
    public function subscribe(Dispatcher $events): void
    {
        if (! class_exists(GeneralNotification::class)) {
            return;
        }

        $events->listen(BookingCompleted::class, function (BookingCompleted $event): void {
            $booking = $event->booking;
            $booking->loadMissing('customer', 'provider');

            $booking->customer?->notify(new GeneralNotification(
                __('How was your visit at :provider? Rate it.', ['provider' => $booking->provider?->name_en ?: $booking->provider?->name_ar]),
                ['scenario' => 'review_request', 'channels' => ['database'], 'meta' => ['notification_type' => 'review', 'source_type' => 'booking', 'source_id' => $booking->getKey(), 'provider_id' => $booking->provider_id]],
            ));
        });
    }
}

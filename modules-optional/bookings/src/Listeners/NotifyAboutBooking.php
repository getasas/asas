<?php

declare(strict_types=1);

namespace Modules\Bookings\Listeners;

use App\Models\User;
use App\Notifications\GeneralNotification;
use Illuminate\Contracts\Events\Dispatcher;
use Modules\Bookings\Events\BookingAccepted;
use Modules\Bookings\Events\BookingCancelled;
use Modules\Bookings\Events\BookingLatePaymentRefunded;
use Modules\Bookings\Events\BookingRejected;
use Modules\Bookings\Events\BookingRequested;
use Modules\Bookings\Events\BookingRestored;
use Modules\Bookings\Models\Booking;
use Modules\Providers\Models\ProviderMember;

/**
 * Inbox notifications when the notifications module is installed (nothing happens without it): the provider's
 * members hear of a new request and of a cancellation by the customer; the customer hears of acceptance, rejection
 * and a cancellation by the provider, the admin or the system. A payment that lands after the hold ran out: both
 * sides hear of a restore, the customer of a refund.
 */
class NotifyAboutBooking
{
    public function subscribe(Dispatcher $events): void
    {
        if (! class_exists(GeneralNotification::class)) {
            return;
        }

        $events->listen(BookingRequested::class, fn (BookingRequested $e) => $this->providerSide($e->booking, 'booking_requested', __('New booking request #:id.', ['id' => $e->booking->getKey()])));
        $events->listen(BookingAccepted::class, fn (BookingAccepted $e) => $this->customerSide($e->booking, 'booking_accepted', __('Your booking #:id was accepted.', ['id' => $e->booking->getKey()])));
        $events->listen(BookingRejected::class, fn (BookingRejected $e) => $this->customerSide($e->booking, 'booking_rejected', __('Your booking #:id was rejected.', ['id' => $e->booking->getKey()])));
        // Both sides were told "cancelled" when the hold ran out: they hear how the late payment ended.
        $events->listen(BookingRestored::class, function (BookingRestored $e): void {
            $this->customerSide($e->booking, 'booking_restored', __('Your payment arrived: booking #:id is back.', ['id' => $e->booking->getKey()]));
            $this->providerSide($e->booking, 'booking_restored', __('Booking #:id is back: its payment arrived after the hold ended.', ['id' => $e->booking->getKey()]));
        });
        $events->listen(BookingLatePaymentRefunded::class, fn (BookingLatePaymentRefunded $e) => $this->customerSide($e->booking, 'booking_late_payment_refunded', __('Your payment for booking #:id arrived after the booking ended and cannot restore it: it will be refunded to your payment method.', ['id' => $e->booking->getKey()])));
        $events->listen(BookingCancelled::class, function (BookingCancelled $e): void {
            $b = $e->booking;

            $b->cancelled_by === Booking::CANCELLED_BY_CUSTOMER
                ? $this->providerSide($b, 'booking_cancelled', __('Booking #:id was cancelled by the customer.', ['id' => $b->getKey()]))
                : $this->customerSide($b, 'booking_cancelled', __('Your booking #:id was cancelled.', ['id' => $b->getKey()]));
        });
    }

    private function customerSide(Booking $booking, string $scenario, string $message): void
    {
        $this->send($booking->customer, $booking, $scenario, $message);
    }

    private function providerSide(Booking $booking, string $scenario, string $message): void
    {
        $ids = ProviderMember::query()->where('provider_id', $booking->provider_id)->pluck('user_id');

        User::query()->whereIn('id', $ids)->get()->each(fn (User $user) => $this->send($user, $booking, $scenario, $message));
    }

    private function send(?User $user, Booking $booking, string $scenario, string $message): void
    {
        $user?->notify(new GeneralNotification($message, ['scenario' => $scenario, 'channels' => ['database'], 'meta' => ['notification_type' => 'booking', 'booking_id' => $booking->getKey()]]));
    }
}

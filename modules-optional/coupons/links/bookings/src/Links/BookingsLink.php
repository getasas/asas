<?php

declare(strict_types=1);

namespace Modules\Coupons\Links;

use Illuminate\Support\Facades\Event;
use Modules\Bookings\Contracts\CheckoutCode;
use Modules\Bookings\Events\BookingCancelled;
use Modules\Bookings\Events\BookingCompleted;
use Modules\Bookings\Events\BookingRejected;
use Modules\Bookings\Events\BookingRestored;
use Modules\Coupons\Exceptions\CouponException;
use Modules\Coupons\Services\CouponCheckout;
use Modules\Coupons\Support\CouponTargets;
use Modules\Payments\Events\PaymentPaid;
use Modules\Payments\Events\PaymentRefunded;

/**
 * coupons + bookings link. Copied in only when both modules are installed; CouponsServiceProvider calls register() when
 * this class exists. It takes the code typed while booking, gives the use back on cancel and reject, and records what
 * the platform paid once the booking's payment is in (payments installed).
 */
final class BookingsLink
{
    public static function register(): void
    {
        app()->bind(CheckoutCode::class, BookingCode::class);

        // The platform pays only out of money it takes: a booking paid to the provider directly takes no code.
        app(CouponTargets::class)->register('bookings', function (): void {
            if (app(CouponCheckout::class)->funder() === 'platform' && config('bookings.payment') !== 'online') {
                throw CouponException::needsOnlinePayment();
            }
        });

        Event::listen([BookingCancelled::class, BookingRejected::class], [FollowBooking::class, 'release']);
        Event::listen(BookingRestored::class, [FollowBooking::class, 'retake']);
        Event::listen(BookingCompleted::class, [FollowBooking::class, 'confirm']);

        if (class_exists(PaymentPaid::class)) {
            Event::listen([PaymentPaid::class, PaymentRefunded::class], FollowBookingPayment::class);
        }
    }
}

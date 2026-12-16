<?php

declare(strict_types=1);

namespace Modules\Bookings\Support;

use App\Models\User;
use Modules\Bookings\Contracts\CheckoutCode;
use Modules\Bookings\Contracts\CodeCheckout;
use Modules\Bookings\Contracts\CodeDiscount;
use Modules\Bookings\Exceptions\BookingException;
use Modules\Bookings\Models\Booking;
use Modules\Providers\Models\Provider;

/** The default: no module takes codes, so a booking that carries one is refused rather than charged in full. */
final class NoCheckoutCode implements CheckoutCode
{
    public function quote(User $customer, Provider $provider, string $code, CodeCheckout $checkout): CodeDiscount
    {
        throw BookingException::codeNotAccepted();
    }

    public function redeem(Booking $booking, User $customer, CodeDiscount $discount, int $savedGrossMinor, string $vatRate): void {}
}

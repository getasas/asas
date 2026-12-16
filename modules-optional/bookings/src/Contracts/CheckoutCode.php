<?php

declare(strict_types=1);

namespace Modules\Bookings\Contracts;

use App\Models\User;
use Modules\Bookings\Exceptions\BookingException;
use Modules\Bookings\Models\Booking;
use Modules\Providers\Models\Provider;

/**
 * Lets another module take a code the customer types while booking (the coupons module). The default binding
 * (`NoCheckoutCode`) refuses every code; a booking without a code never calls this.
 *
 * Money rules as in ServicePricing: a discount is in minor units, off the price BEFORE VAT, and it comes on top of
 * the pricing seam's own discounts.
 */
interface CheckoutCode
{
    /**
     * What the code gives for this booking. Read only.
     *
     * @throws \App\Core\Exceptions\DomainException when the code cannot be used
     */
    public function quote(User $customer, Provider $provider, string $code, CodeCheckout $checkout): CodeDiscount;

    /**
     * Called inside the booking transaction, after the booking and its items are saved and after the pricing seam.
     * Take what the quote promised, or refuse.
     *
     * @param  int  $savedGrossMinor  what the customer pays less because of the code, VAT included
     *
     * @throws \App\Core\Exceptions\DomainException|BookingException
     */
    public function redeem(Booking $booking, User $customer, CodeDiscount $discount, int $savedGrossMinor, string $vatRate): void;
}

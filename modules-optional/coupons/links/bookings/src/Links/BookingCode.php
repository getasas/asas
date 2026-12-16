<?php

declare(strict_types=1);

namespace Modules\Coupons\Links;

use App\Models\User;
use Modules\Bookings\Contracts\CheckoutCode;
use Modules\Bookings\Contracts\CodeCheckout;
use Modules\Bookings\Contracts\CodeDiscount;
use Modules\Bookings\Models\Booking;
use Modules\Coupons\Models\CouponRedemption;
use Modules\Coupons\Services\CouponCheckout;
use Modules\Coupons\Support\CouponQuote;
use Modules\Providers\Models\Provider;

/** The coupons side of the bookings code seam. */
final class BookingCode implements CheckoutCode
{
    public function __construct(private readonly CouponCheckout $checkout) {}

    public function quote(User $customer, Provider $provider, string $code, CodeCheckout $checkout): CodeDiscount
    {
        $quote = $this->checkout->quote($code, $customer, 'bookings', array_sum($checkout->lines), $checkout->discounted);

        return new CodeDiscount(
            lines: self::share($quote->discountMinor, $checkout->lines),
            ref: 'coupon:'.$quote->couponId,
            platformFunded: $this->checkout->funder() === CouponRedemption::PLATFORM,
        );
    }

    public function redeem(Booking $booking, User $customer, CodeDiscount $discount, int $savedGrossMinor, string $vatRate): void
    {
        $off   = array_sum($discount->lines);
        $quote = new CouponQuote((int) substr($discount->ref, 7), '', 'bookings', (int) $booking->subtotal_minor + $off, $off);

        $this->checkout->reserve($quote, $customer, $booking->getMorphClass(), (int) $booking->getKey(), $savedGrossMinor, $vatRate);
    }

    /**
     * The discount over the lines in proportion to their price, without losing or inventing a minor unit (largest
     * remainder; ties go to the earlier line). The discount is never more than the lines together.
     *
     * @param  array<int, int>  $lines  service id => price
     * @return array<int, int>
     */
    public static function share(int $discount, array $lines): array
    {
        $total = array_sum($lines);
        $parts = $remainders = [];

        foreach ($lines as $id => $price) {
            $parts[$id]      = $total === 0 ? 0 : intdiv($discount * $price, $total);
            $remainders[$id] = $total === 0 ? 0 : ($discount * $price) % $total;
        }

        arsort($remainders); // stable: equal remainders keep their order
        $left = $total === 0 ? 0 : $discount - array_sum($parts);

        foreach (array_keys($remainders) as $id) {
            if ($left < 1) {
                break;
            }

            $parts[$id]++;
            $left--;
        }

        return $parts;
    }
}

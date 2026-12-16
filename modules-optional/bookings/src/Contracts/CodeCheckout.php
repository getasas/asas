<?php

declare(strict_types=1);

namespace Modules\Bookings\Contracts;

/** The booking a code is tried on: what each service costs before VAT, after the pricing seam's discounts. */
final readonly class CodeCheckout
{
    /**
     * @param  array<int, int>  $lines  service id => price before VAT in minor units, after other discounts
     * @param  bool  $discounted  the pricing seam (an offer) already lowered a price
     * @param  bool  $paidInApp  bookings.payment is online
     */
    public function __construct(
        public array $lines,
        public bool $discounted,
        public bool $paidInApp,
    ) {}
}

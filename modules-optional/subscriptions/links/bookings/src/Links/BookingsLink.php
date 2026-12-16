<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Links;

use Modules\Bookings\Contracts\BookingCommission;

/**
 * subscriptions + bookings link. Copied in only when both modules are installed; SubscriptionsServiceProvider calls
 * register() when this class exists. It rebinds the commission of an online booking: a provider with a plan that sets
 * `commission_percent` pays that percent of the price before VAT; every other provider keeps the bookings rate
 * (`bookings.commission_percent`). Only the commission rate changes: the bookings flow, VAT on the commission and the
 * split stay as bookings made them.
 */
final class BookingsLink
{
    public static function register(): void
    {
        app()->bind(BookingCommission::class, PlanCommission::class);
    }
}

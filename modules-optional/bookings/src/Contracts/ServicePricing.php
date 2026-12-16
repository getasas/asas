<?php

declare(strict_types=1);

namespace Modules\Bookings\Contracts;

use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Modules\Bookings\Exceptions\BookingException;
use Modules\Bookings\Models\BookableService;
use Modules\Bookings\Models\Booking;
use Modules\Providers\Models\Provider;

/**
 * Lets another module lower the price of a service when a booking is made (an offers module, later a loyalty or
 * corporate rate). The default binding (`NoPricing`) does nothing.
 *
 * Money rules: a discount is an integer in minor units, taken off the price BEFORE VAT. BookingFlow then computes VAT
 * per line on the discounted net, and the commission on the sum of the discounted nets. A discount is clamped to the
 * line's price. The price is fixed when the customer books: a reschedule never prices again.
 */
interface ServicePricing
{
    /**
     * What the customer is offered now, before the booking is created. Read only: it changes nothing.
     *
     * @param  Collection<int, BookableService>  $services  keyed by service id
     * @return array<int, ServiceDiscount> only the services that get a discount, keyed by service id
     */
    public function quote(Provider $provider, Collection $services, CarbonInterface $now): array;

    /**
     * Called inside the booking transaction, after the provider row is locked and the booking and its items are
     * saved. Take what the quote promised (a use of a limited offer) and refuse with a BookingException when it no
     * longer holds: the quote can be stale, so do not trust its numbers, check them again under your own locks.
     *
     * @param  array<int, ServiceDiscount>  $quote
     *
     * @throws BookingException
     */
    public function redeem(Booking $booking, array $quote, CarbonInterface $now): void;
}

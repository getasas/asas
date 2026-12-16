<?php

declare(strict_types=1);

namespace Modules\Bookings\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Modules\Bookings\Contracts\ServicePricing;
use Modules\Bookings\Models\Booking;
use Modules\Providers\Models\Provider;

/** The default: every service is sold at its own price. */
final class NoPricing implements ServicePricing
{
    public function quote(Provider $provider, Collection $services, CarbonInterface $now): array
    {
        return [];
    }

    public function redeem(Booking $booking, array $quote, CarbonInterface $now): void {}
}

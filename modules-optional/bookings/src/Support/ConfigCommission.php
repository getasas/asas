<?php

declare(strict_types=1);

namespace Modules\Bookings\Support;

use App\Support\Money;
use Modules\Bookings\Contracts\BookingCommission;
use Modules\Ledger\Support\Rounding;
use Modules\Providers\Models\Provider;

/** One percentage of the price before VAT for every provider (config bookings.commission_percent), half-up. */
final class ConfigCommission implements BookingCommission
{
    public function platformPart(Provider $provider, Money $net, Money $total): Money
    {
        $minor = Rounding::percentOf($net->minor, (string) config('bookings.commission_percent', '0'));

        return Money::ofMinor(min($minor, $net->minor), $net->currency);
    }
}

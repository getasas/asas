<?php

declare(strict_types=1);

namespace Modules\Bookings\Contracts;

use App\Support\Money;
use Modules\Providers\Models\Provider;

/**
 * The platform's commission on an online booking when payments splits the money (PAYMENTS_SPLIT=on), BEFORE VAT.
 * BookingFlow adds the VAT on the commission (project VAT rate, rounded half-up) and the provider's gateway
 * destination gets the rest of the payment (lead, 2026-12-09: the rate is applied before VAT, the VAT on the
 * commission comes out of the provider's share). The default reads `bookings.commission_percent` (0). A
 * commission module rebinds this interface in the container to apply its own rates (global, per provider, per
 * category).
 */
interface BookingCommission
{
    /**
     * @param  Money  $net  the booking's price before VAT
     * @param  Money  $total  what the customer pays (net plus VAT per line)
     * @return Money the commission before VAT, never more than $net
     */
    public function platformPart(Provider $provider, Money $net, Money $total): Money;
}

<?php

declare(strict_types=1);

namespace Modules\Payments\Enums;

/**
 * What a driver can do. A driver says which it supports (GatewayDriver::supports); in production each
 * driver and feature pair must also be listed in PAYMENTS_TESTED (for example moyasar:pay,moyasar:refund).
 */
enum Feature: string
{
    case Pay         = 'pay';
    case Refund      = 'refund';
    case Capture     = 'capture';      // authorize first, then capture or void (payments.capture = manual)
    case Split       = 'split';        // the gateway splits the charge between destinations (payments.split = on)
    case ChargeSaved = 'charge_saved'; // charge a saved card with the customer absent (payments.saved-cards = on)
}

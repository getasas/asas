<?php

declare(strict_types=1);

namespace Modules\Payments\Exceptions;

use App\Core\Exceptions\DomainException;

/** Unknown driver, missing credentials, the stub in production, or an untested driver in production. */
final class DriverUnavailable extends DomainException
{
    public function __construct(string $reason)
    {
        parent::__construct('PAYMENT_DRIVER_UNAVAILABLE', __('Payments are not available.'), 503, ['reason' => $reason]);
    }
}

<?php

declare(strict_types=1);

namespace Modules\Payments\Exceptions;

use App\Core\Exceptions\DomainException;

/** The same reference was used again for a different amount, currency or owner. */
final class ReferenceConflict extends DomainException
{
    public function __construct()
    {
        parent::__construct('PAYMENT_REFERENCE_CONFLICT', __('This payment reference was already used for a different payment.'), 409);
    }
}

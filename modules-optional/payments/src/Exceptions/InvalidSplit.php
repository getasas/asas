<?php

declare(strict_types=1);

namespace Modules\Payments\Exceptions;

use App\Core\Exceptions\DomainException;

/** A split (payments.split = on) that cannot be sent: missing, over the amount, duplicated, empty shares or another currency. */
final class InvalidSplit extends DomainException
{
    public function __construct(string $message)
    {
        parent::__construct('PAYMENT_SPLIT_INVALID', $message, 422);
    }
}

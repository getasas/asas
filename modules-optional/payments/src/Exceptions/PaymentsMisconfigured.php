<?php

declare(strict_types=1);

namespace Modules\Payments\Exceptions;

use RuntimeException;

/** The payments install options ask for something the chosen driver cannot do. Raised at boot and before a new payment. */
final class PaymentsMisconfigured extends RuntimeException
{
    /** @param  list<string>  $errors */
    public function __construct(array $errors)
    {
        parent::__construct('Payments configuration: '.implode(' ', $errors));
    }
}

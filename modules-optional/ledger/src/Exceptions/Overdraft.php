<?php

declare(strict_types=1);

namespace Modules\Ledger\Exceptions;

use App\Core\Exceptions\DomainException;

/** A line marked noOverdraft() would take its account below zero. Nothing was posted. */
final class Overdraft extends DomainException
{
    public function __construct()
    {
        parent::__construct('LEDGER_INSUFFICIENT_BALANCE', __('Insufficient balance.'), 422);
    }
}

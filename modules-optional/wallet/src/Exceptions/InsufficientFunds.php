<?php

declare(strict_types=1);

namespace Modules\Wallet\Exceptions;

use App\Core\Exceptions\DomainException;

final class InsufficientFunds extends DomainException
{
    public function __construct()
    {
        parent::__construct('WALLET_INSUFFICIENT_FUNDS', __('Insufficient wallet balance.'), 422);
    }
}

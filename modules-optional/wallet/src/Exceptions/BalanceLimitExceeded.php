<?php

declare(strict_types=1);

namespace Modules\Wallet\Exceptions;

use App\Core\Exceptions\DomainException;

final class BalanceLimitExceeded extends DomainException
{
    public function __construct()
    {
        parent::__construct('WALLET_BALANCE_LIMIT', __('The wallet balance limit would be exceeded.'), 422);
    }
}

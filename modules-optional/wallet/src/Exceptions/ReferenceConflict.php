<?php

declare(strict_types=1);

namespace Modules\Wallet\Exceptions;

use App\Core\Exceptions\DomainException;

/** The reference was already used for a different movement (other type or amount). */
final class ReferenceConflict extends DomainException
{
    public function __construct()
    {
        parent::__construct('WALLET_REFERENCE_CONFLICT', __('This reference was already used for a different transaction.'), 409);
    }
}

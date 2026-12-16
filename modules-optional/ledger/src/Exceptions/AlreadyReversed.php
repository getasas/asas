<?php

declare(strict_types=1);

namespace Modules\Ledger\Exceptions;

use App\Core\Exceptions\DomainException;

/** The entry already has a reversal, posted under another key. Nothing was posted. */
final class AlreadyReversed extends DomainException
{
    public function __construct()
    {
        parent::__construct('LEDGER_ALREADY_REVERSED', __('This entry was already reversed.'), 409);
    }
}

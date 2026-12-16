<?php

declare(strict_types=1);

namespace Modules\Ledger\Exceptions;

use App\Core\Exceptions\DomainException;

/** The idempotency key was already used for a different posting (other kind or lines). Nothing was posted. */
final class IdempotencyConflict extends DomainException
{
    public function __construct(string $key)
    {
        parent::__construct('LEDGER_IDEMPOTENCY_CONFLICT', __('This reference was already used for a different posting.'), 409, ['key' => $key]);
    }
}

<?php

declare(strict_types=1);

namespace Modules\Providers\Exceptions;

use App\Core\Exceptions\DomainException;

/** A change the provider's state does not allow (already a member, wrong status for the action, ...). */
final class ProviderConflict extends DomainException
{
    public function __construct(string $code, string $message)
    {
        parent::__construct($code, $message, 409);
    }
}

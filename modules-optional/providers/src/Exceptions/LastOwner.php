<?php

declare(strict_types=1);

namespace Modules\Providers\Exceptions;

use App\Core\Exceptions\DomainException;

/** The last owner cannot leave or be removed: a provider always has an owner. */
final class LastOwner extends DomainException
{
    public function __construct()
    {
        parent::__construct('PROVIDER_LAST_OWNER', __('The last owner cannot leave. Close the provider instead.'), 409);
    }
}

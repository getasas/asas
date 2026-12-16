<?php

declare(strict_types=1);

namespace Modules\Providers\Exceptions;

use App\Core\Exceptions\DomainException;

/** Option block-on-debt is on and part of the provider's debt is older than providers.debt_block_after_days: no new work. */
final class ProviderHasDebt extends DomainException
{
    public function __construct()
    {
        parent::__construct('PROVIDER_HAS_DEBT', __('This provider has a debt open for too long and cannot take new work until it is paid.'), 403);
    }
}

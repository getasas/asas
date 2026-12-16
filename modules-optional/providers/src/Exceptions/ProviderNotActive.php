<?php

declare(strict_types=1);

namespace Modules\Providers\Exceptions;

use App\Core\Exceptions\DomainException;

/** The provider is pending, suspended or closed, and the ability is not one of those allowed in that status. */
final class ProviderNotActive extends DomainException
{
    public function __construct(string $status)
    {
        parent::__construct('PROVIDER_NOT_ACTIVE', __('This provider is not active.'), 403, ['status' => $status]);
    }
}

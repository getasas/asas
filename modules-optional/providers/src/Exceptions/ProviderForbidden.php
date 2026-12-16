<?php

declare(strict_types=1);

namespace Modules\Providers\Exceptions;

use App\Core\Exceptions\DomainException;

/** The member's role does not grant the ability the route asks for. */
final class ProviderForbidden extends DomainException
{
    public function __construct(string $ability)
    {
        parent::__construct('PROVIDER_FORBIDDEN', __('Your role in this provider does not allow this.'), 403, ['ability' => $ability]);
    }
}

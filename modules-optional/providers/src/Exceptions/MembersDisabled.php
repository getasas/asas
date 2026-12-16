<?php

declare(strict_types=1);

namespace Modules\Providers\Exceptions;

use App\Core\Exceptions\DomainException;

/** Option members is owner-only: a provider has no team to invite. */
final class MembersDisabled extends DomainException
{
    public function __construct()
    {
        parent::__construct('PROVIDER_MEMBERS_DISABLED', __('Teams are not enabled: a provider has only its owner.'), 403);
    }
}

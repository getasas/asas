<?php

declare(strict_types=1);

namespace Modules\Providers\Exceptions;

use App\Core\Exceptions\DomainException;

/**
 * One answer for every reason (unknown token, expired, used, revoked, meant for someone else, identifier not
 * verified), so a guess learns nothing.
 */
final class InviteInvalid extends DomainException
{
    public function __construct()
    {
        parent::__construct('PROVIDER_INVITE_INVALID', __('This invitation is not valid.'), 422);
    }
}

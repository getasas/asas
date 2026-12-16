<?php

declare(strict_types=1);

namespace Modules\Approvals\Exceptions;

use App\Core\Exceptions\DomainException;

/** The request was already approved or rejected. Nothing changed. */
final class AlreadyDecided extends DomainException
{
    public function __construct()
    {
        parent::__construct('APPROVAL_ALREADY_DECIDED', __('This request was already decided.'), 409);
    }
}

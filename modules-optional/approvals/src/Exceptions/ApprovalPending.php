<?php

declare(strict_types=1);

namespace Modules\Approvals\Exceptions;

use App\Core\Exceptions\DomainException;

/** The record already has a request waiting; decide it before proposing another. */
final class ApprovalPending extends DomainException
{
    public function __construct()
    {
        parent::__construct('APPROVAL_PENDING', __('A change to this record is already waiting for approval.'), 409);
    }
}

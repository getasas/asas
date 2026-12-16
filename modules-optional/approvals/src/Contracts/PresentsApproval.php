<?php

declare(strict_types=1);

namespace Modules\Approvals\Contracts;

/**
 * Optional, on an Approvable: how a stored value is shown to the reviewer (the admin API). A model that keeps a
 * field encrypted inside the request (bank details) turns it back into something readable here.
 */
interface PresentsApproval
{
    public function presentApprovalValue(string $field, mixed $value): mixed;
}

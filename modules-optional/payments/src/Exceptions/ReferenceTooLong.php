<?php

declare(strict_types=1);

namespace Modules\Payments\Exceptions;

use App\Core\Exceptions\DomainException;

/**
 * A payment or refund reference is empty or longer than the limit. References are made by our own code, never typed
 * by a user, so this is a bug to fix in the caller; it is raised before any database or gateway call (MySQL would
 * give a 500, sqlite would not notice).
 */
final class ReferenceTooLong extends DomainException
{
    public function __construct(int $max)
    {
        parent::__construct('PAYMENT_REFERENCE_INVALID', __('A payment reference must be 1 to :max characters.', ['max' => $max]), 422);
    }
}

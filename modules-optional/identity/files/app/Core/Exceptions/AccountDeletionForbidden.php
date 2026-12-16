<?php

declare(strict_types=1);

namespace App\Core\Exceptions;

/** Thrown when an account may not delete itself (admin and super admin accounts). Maps to 403. */
class AccountDeletionForbidden extends DomainException
{
    public function __construct(?string $message = null)
    {
        parent::__construct(ErrorCode::PERMISSION_DENIED, $message ?? __('This account cannot be deleted from the app.'), 403);
    }
}

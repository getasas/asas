<?php

declare(strict_types=1);

namespace Modules\Providers\Exceptions;

use App\Core\Exceptions\DomainException;

/** A debt payment or write-off cannot be recorded as asked (no reason, more than is open, a reference used otherwise). */
final class ProviderDebtNotAllowed extends DomainException
{
    public function __construct(string $message, string $code = 'PROVIDER_DEBT_NOT_ALLOWED', int $status = 422)
    {
        parent::__construct($code, $message, $status);
    }

    public static function conflict(string $reference): self
    {
        return new self(__('The reference :reference was already used for a different record.', ['reference' => $reference]), 'PROVIDER_DEBT_REFERENCE_CONFLICT', 409);
    }
}

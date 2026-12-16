<?php

declare(strict_types=1);

namespace Modules\Payments\Exceptions;

use App\Core\Exceptions\DomainException;

/** A chargeback or a refund correction cannot be recorded as asked (not paid, too much, already recorded otherwise). */
final class ChargebackNotAllowed extends DomainException
{
    public function __construct(string $message, string $code = 'PAYMENT_CHARGEBACK_NOT_ALLOWED', int $status = 422)
    {
        parent::__construct($code, $message, $status);
    }

    public static function conflict(string $reference): self
    {
        return new self(__('The reference :reference was already used for a different record.', ['reference' => $reference]), 'PAYMENT_REFERENCE_CONFLICT', 409);
    }
}

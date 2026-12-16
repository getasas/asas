<?php

declare(strict_types=1);

namespace Modules\Payments\Exceptions;

use App\Core\Exceptions\DomainException;

/** The payment cannot be refunded as asked: not paid, the amount is more than what is left, or a refund is in flight. */
final class RefundNotAllowed extends DomainException
{
    public function __construct(string $message, string $code = 'PAYMENT_REFUND_NOT_ALLOWED', int $status = 422)
    {
        parent::__construct($code, $message, $status);
    }

    public static function notPaid(): self
    {
        return new self(__('Only a paid payment can be refunded.'));
    }

    public static function tooMuch(int $left): self
    {
        return new self(__('The refund is more than what is left to refund (:left).', ['left' => $left]));
    }

    public static function inProgress(): self
    {
        return new self(__('Another refund of this payment is still in progress.'), 'PAYMENT_REFUND_IN_PROGRESS', 409);
    }
}

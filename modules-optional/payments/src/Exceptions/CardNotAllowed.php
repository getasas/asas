<?php

declare(strict_types=1);

namespace Modules\Payments\Exceptions;

use App\Core\Exceptions\DomainException;

/** Saving or charging a saved card was asked where it is not allowed: the option is off, no customer, an expired or foreign card. */
final class CardNotAllowed extends DomainException
{
    public function __construct(string $message, string $code = 'PAYMENT_CARD_NOT_ALLOWED', int $status = 422)
    {
        parent::__construct($code, $message, $status);
    }

    public static function off(): self
    {
        return new self(__('Saving cards is not turned on.'));
    }

    public static function needsCustomer(): self
    {
        return new self(__('A card can only be saved for a signed-in customer.'));
    }

    public static function needsConsent(): self
    {
        return new self(__('The customer must agree to be charged later before a card is saved.'));
    }

    public static function expired(): self
    {
        return new self(__('This card has expired.'), 'PAYMENT_CARD_EXPIRED');
    }

    public static function notFound(): self
    {
        return new self(__('Card not found.'), 'PAYMENT_CARD_NOT_FOUND', 404);
    }
}

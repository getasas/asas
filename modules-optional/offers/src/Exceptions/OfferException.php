<?php

declare(strict_types=1);

namespace Modules\Offers\Exceptions;

use App\Core\Exceptions\DomainException;

/** Every refusal of the offers module: a machine code, a message and the HTTP status. */
final class OfferException extends DomainException
{
    public static function notPending(): self
    {
        return new self('OFFER_NOT_PENDING', __('This offer is not waiting for approval.'), 409);
    }

    public static function noServices(): self
    {
        return new self('OFFER_NO_SERVICES', __('An offer needs at least one service.'), 422);
    }

    public static function invalidServices(): self
    {
        return new self('OFFER_INVALID_SERVICES', __('Pick services of this provider.'), 422);
    }

    public static function invalidDiscount(string $message): self
    {
        return new self('OFFER_INVALID_DISCOUNT', $message, 422);
    }

    public static function invalidDates(): self
    {
        return new self('OFFER_INVALID_DATES', __('The end must be after the start, and in the future.'), 422);
    }

    public static function alreadyDisabled(): self
    {
        return new self('OFFER_ALREADY_DISABLED', __('This offer is already disabled.'), 409);
    }

    public static function notDisabled(): self
    {
        return new self('OFFER_NOT_DISABLED', __('This offer is not disabled.'), 409);
    }
}

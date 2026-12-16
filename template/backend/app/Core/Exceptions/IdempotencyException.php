<?php

declare(strict_types=1);

namespace App\Core\Exceptions;

/**
 * A request was refused by the idempotency middleware.
 */
final class IdempotencyException extends DomainException
{
    public static function keyRequired(): self
    {
        return new self(ErrorCode::IDEMPOTENCY_KEY_REQUIRED, __('An Idempotency-Key header is required.'), 422);
    }

    public static function keyInvalid(): self
    {
        return new self(ErrorCode::IDEMPOTENCY_KEY_INVALID, __('The Idempotency-Key header is not valid.'), 422);
    }

    public static function keyReused(): self
    {
        return new self(
            ErrorCode::IDEMPOTENCY_KEY_REUSED,
            __('This Idempotency-Key was already used with a different request.'),
            422,
        );
    }

    public static function inProgress(): self
    {
        return new self(
            ErrorCode::IDEMPOTENCY_CONFLICT,
            __('A request with this Idempotency-Key is already being processed.'),
            409,
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Core\Exceptions;

/**
 * Thrown when input validation fails at the domain level.
 *
 * Maps to HTTP 422 Unprocessable Entity. Distinct from Laravel's
 * built-in ValidationException — this is for domain-layer validation
 * (e.g., empty payload to repository, invalid ValueObject construction)
 * rather than HTTP request validation.
 *
 * @package App\Core\Exceptions
 *
 * @see ErrorCode::VALIDATION_FAILED
 *
 * @example
 * throw new ValidationFailedException(
 *     errorCode: ErrorCode::EMPTY_PAYLOAD,
 *     message: 'Cannot create entity with empty data',
 *     context: ['operation' => 'create', 'model' => 'User']
 * );
 */
class ValidationFailedException extends DomainException
{
    public function __construct(
        string $errorCode = ErrorCode::VALIDATION_FAILED,
        string $message = 'Validation failed',
        array $context = [],
    ) {
        parent::__construct(
            errorCode: $errorCode,
            message: $message,
            httpStatus: 422,
            context: $context,
        );
    }
}

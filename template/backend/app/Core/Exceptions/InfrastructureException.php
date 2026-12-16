<?php

declare(strict_types=1);

namespace App\Core\Exceptions;

/**
 * Thrown when an infrastructure service fails or is unavailable.
 *
 * Maps to HTTP 503 Service Unavailable. Used for external service failures
 * (payment gateway down, SMS provider timeout), missing container bindings,
 * and circuit breaker activations.
 *
 * @package App\Core\Exceptions
 *
 * @see ErrorCode::INFRASTRUCTURE_FAILURE
 * @see ErrorCode::CIRCUIT_OPEN
 * @see ErrorCode::MISSING_BINDING
 *
 * @example
 * throw new InfrastructureException(
 *     errorCode: ErrorCode::CIRCUIT_OPEN,
 *     message: 'Payment service temporarily unavailable',
 *     context: ['service' => 'stripe', 'state' => 'open']
 * );
 */
class InfrastructureException extends DomainException
{
    public function __construct(
        string $errorCode = ErrorCode::INFRASTRUCTURE_FAILURE,
        string $message = 'Infrastructure service unavailable',
        array $context = [],
    ) {
        parent::__construct(
            errorCode: $errorCode,
            message: $message,
            httpStatus: 503,
            context: $context,
        );
    }
}

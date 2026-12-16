<?php

declare(strict_types=1);

namespace App\Core\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Base exception for all domain-level errors in the application.
 *
 * Domain exceptions carry machine-readable error codes, HTTP status codes,
 * and contextual data. The global exception handler maps these to consistent
 * API error responses without exposing internal details in production.
 *
 * All domain exceptions extend this class to ensure a uniform error contract
 * across the entire application.
 *
 * @package App\Core\Exceptions
 *
 * @see ErrorCode
 * @see EntityNotFoundException
 * @see ValidationFailedException
 * @see InfrastructureException
 */
abstract class DomainException extends RuntimeException
{
    /**
     * @param  string  $errorCode  Machine-readable error code from ErrorCode constants
     * @param  string  $message  Human-readable error message
     * @param  int  $httpStatus  HTTP status code to return (default: 500)
     * @param  array  $context  Additional context for debugging (excluded in production responses)
     * @param  Throwable|null  $previous  Previous exception for chaining
     */
    public function __construct(
        public readonly string $errorCode,
        string $message = '',
        public readonly int $httpStatus = 500,
        public readonly array $context = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}

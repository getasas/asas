<?php

declare(strict_types=1);

namespace App\Core\Exceptions;

/**
 * Thrown when a requested entity cannot be found by its identifier.
 *
 * Maps to HTTP 404 Not Found. The error code identifies the resource type
 * that was not found, allowing API consumers to handle missing resources
 * programmatically.
 *
 * @package App\Core\Exceptions
 *
 * @see ErrorCode::ENTITY_NOT_FOUND
 *
 * @example
 * throw new EntityNotFoundException(
 *     errorCode: ErrorCode::ENTITY_NOT_FOUND,
 *     message: 'Order #123 not found',
 *     context: ['model' => 'Order', 'id' => 123]
 * );
 */
class EntityNotFoundException extends DomainException
{
    public function __construct(
        string $errorCode = ErrorCode::ENTITY_NOT_FOUND,
        string $message = 'Entity not found',
        array $context = [],
    ) {
        parent::__construct(
            errorCode: $errorCode,
            message: $message,
            httpStatus: 404,
            context: $context,
        );
    }
}

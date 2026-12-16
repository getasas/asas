<?php

declare(strict_types=1);

namespace App\Core\Exceptions;

/**
 * Central registry of machine-readable error codes.
 *
 * All error codes are string constants for discoverability and IDE autocomplete.
 * API consumers use these codes to programmatically handle specific error conditions
 * without relying on human-readable messages which may change or be localized.
 *
 * @package App\Core\Exceptions
 *
 * @see DomainException
 */
final class ErrorCode
{
    # ── Entity Errors ─────────────────────────────────────────────────────────

    /** @var string Requested entity does not exist */
    public const ENTITY_NOT_FOUND = 'ENTITY_NOT_FOUND';

    /** @var string Entity already exists (uniqueness violation) */
    public const ENTITY_ALREADY_EXISTS = 'ENTITY_ALREADY_EXISTS';

    # ── Business Rule Errors ──────────────────────────────────────────────────

    /** @var string One or more business rules were violated */
    public const BUSINESS_RULE_VIOLATED = 'BUSINESS_RULE_VIOLATED';

    /** @var string Operation not allowed in the current state */
    public const INVALID_STATE_TRANSITION = 'INVALID_STATE_TRANSITION';

    # ── Validation Errors ─────────────────────────────────────────────────────

    /** @var string Request validation failed */
    public const VALIDATION_FAILED = 'VALIDATION_FAILED';

    /** @var string Required data was empty or missing */
    public const EMPTY_PAYLOAD = 'EMPTY_PAYLOAD';

    # ── Authentication & Authorization ────────────────────────────────────────

    /** @var string User is not authenticated */
    public const UNAUTHENTICATED = 'UNAUTHENTICATED';

    /** @var string User lacks the required permission */
    public const PERMISSION_DENIED = 'PERMISSION_DENIED';

    /** @var string Account is inactive or banned */
    public const ACCOUNT_INACTIVE = 'ACCOUNT_INACTIVE';

    # ── Infrastructure Errors ─────────────────────────────────────────────────

    /** @var string An external service failed or is unavailable */
    public const INFRASTRUCTURE_FAILURE = 'INFRASTRUCTURE_FAILURE';

    /** @var string Circuit breaker is open for the target service */
    public const CIRCUIT_OPEN = 'CIRCUIT_OPEN';

    /** @var string Required contract binding is missing from the container */
    public const MISSING_BINDING = 'MISSING_BINDING';

    # ── Rate Limiting & Idempotency ───────────────────────────────────────────

    /** @var string Request rate limit exceeded */
    public const RATE_LIMITED = 'RATE_LIMITED';

    /** @var string Duplicate request detected (idempotency conflict) */
    public const IDEMPOTENCY_CONFLICT = 'IDEMPOTENCY_CONFLICT';

    /** @var string The route needs an Idempotency-Key header and none was sent */
    public const IDEMPOTENCY_KEY_REQUIRED = 'IDEMPOTENCY_KEY_REQUIRED';

    /** @var string The Idempotency-Key header is malformed */
    public const IDEMPOTENCY_KEY_INVALID = 'IDEMPOTENCY_KEY_INVALID';

    /** @var string The Idempotency-Key was already used with a different request */
    public const IDEMPOTENCY_KEY_REUSED = 'IDEMPOTENCY_KEY_REUSED';

    # ── Payment Errors ────────────────────────────────────────────────────────

    /** @var string Payment processing failed */
    public const PAYMENT_FAILED = 'PAYMENT_FAILED';

    /** @var string Webhook signature verification failed */
    public const WEBHOOK_INVALID_SIGNATURE = 'WEBHOOK_INVALID_SIGNATURE';

    # ── General ───────────────────────────────────────────────────────────────

    /** @var string Unexpected internal error */
    public const INTERNAL_ERROR = 'INTERNAL_ERROR';
}

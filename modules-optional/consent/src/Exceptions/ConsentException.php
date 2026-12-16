<?php

declare(strict_types=1);

namespace Modules\Consent\Exceptions;

use App\Core\Exceptions\DomainException;

/** Every refusal of the consent module: a machine code, a message and the HTTP status. */
final class ConsentException extends DomainException
{
    public static function published(): self
    {
        return new self('CONSENT_ALREADY_PUBLISHED', __('A published version cannot be changed. Write a new one.'), 409);
    }

    public static function unknownDocument(): self
    {
        return new self('CONSENT_DOCUMENT_UNKNOWN', __('This document version was not found.'), 422);
    }

    public static function outdated(): self
    {
        return new self('CONSENT_OUTDATED', __('There is a newer version. Read it and accept it.'), 409);
    }
}

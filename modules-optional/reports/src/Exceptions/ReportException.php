<?php

declare(strict_types=1);

namespace Modules\Reports\Exceptions;

use App\Core\Exceptions\DomainException;

/** Every refusal of the reports module: a machine code, a message and the HTTP status. */
final class ReportException extends DomainException
{
    /** Also what an unregistered type, a hidden item and a missing item get: nothing is revealed. */
    public static function targetNotFound(): self
    {
        return new self('REPORT_TARGET_NOT_FOUND', __('This item was not found.'), 404);
    }

    public static function reportNotFound(): self
    {
        return new self('REPORT_NOT_FOUND', __('This report was not found.'), 404);
    }

    public static function ownContent(): self
    {
        return new self('REPORT_OWN_CONTENT', __('You cannot report your own content.'), 422);
    }

    public static function tooMany(): self
    {
        return new self('REPORT_LIMIT_REACHED', __('You have sent too many reports today. Try again tomorrow.'), 429);
    }

    public static function alreadyDecided(): self
    {
        return new self('REPORT_ALREADY_DECIDED', __('This report has already been decided.'), 409);
    }

    public static function cannotHide(): self
    {
        return new self('REPORT_CANNOT_HIDE', __('This content cannot be hidden from here.'), 422);
    }

    public static function notHidden(): self
    {
        return new self('REPORT_NOT_HIDDEN', __('This content was not hidden through a report.'), 422);
    }

    public static function unavailable(): self
    {
        return new self('REPORT_TARGET_UNAVAILABLE', __('The reported item is no longer available.'), 422);
    }

    public static function blockSelf(): self
    {
        return new self('BLOCK_SELF', __('You cannot block yourself.'), 422);
    }

    public static function tooManyBlocks(): self
    {
        return new self('BLOCK_LIMIT_REACHED', __('You have blocked too many people today. Try again tomorrow.'), 429);
    }
}

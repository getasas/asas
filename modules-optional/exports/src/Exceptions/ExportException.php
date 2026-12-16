<?php

declare(strict_types=1);

namespace Modules\Exports\Exceptions;

use App\Core\Exceptions\DomainException;

/** Every refusal of the exports endpoints: a machine code, a message and the HTTP status. */
final class ExportException extends DomainException
{
    public static function unknownList(): self
    {
        return new self('EXPORT_UNKNOWN_LIST', __('This list cannot be exported.'), 404);
    }

    public static function notAllowed(): self
    {
        return new self('EXPORT_NOT_ALLOWED', __('You are not allowed to export this list.'), 403);
    }

    public static function unknownFilter(string $filter): self
    {
        return new self('EXPORT_UNKNOWN_FILTER', __('This list has no filter named :filter.', ['filter' => $filter]), 422);
    }

    public static function tooManyRows(int $count, int $max): self
    {
        return new self('EXPORT_TOO_MANY_ROWS', __('This export has :count rows and the most is :max. Narrow it with a filter.', ['count' => $count, 'max' => $max]), 422);
    }

    public static function busy(): self
    {
        return new self('EXPORT_BUSY', __('An export is already running. Wait for it to finish.'), 409);
    }

    public static function notReady(): self
    {
        return new self('EXPORT_NOT_READY', __('This export has no file to download.'), 409);
    }

    public static function notFound(): self
    {
        return new self('EXPORT_NOT_FOUND', __('Export not found.'), 404);
    }
}

<?php

declare(strict_types=1);

namespace Modules\Exports\Exceptions;

use RuntimeException;

/**
 * Why a running export stopped. Only the reason code is stored; the sentence is written in the reader's language
 * (`Export::errorMessage()`).
 */
final class ExportFailed extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct("Export failed: {$reason}");
    }
}

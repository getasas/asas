<?php

declare(strict_types=1);

namespace Modules\Exports\Events;

use Modules\Exports\Models\Export;

/** A job ended: the export is ready, or it failed. Fired in the language of whoever asked for it. */
final class ExportFinished
{
    public function __construct(public readonly Export $export) {}
}

<?php

declare(strict_types=1);

namespace Modules\Reports\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * Optional, on a ReportTarget: the reported content as the admin reads it (a text, a rating). Taken as evidence when the
 * report is made and shown again live in the detail. Plain scalars and lists only; nothing the admin should not read.
 */
interface PresentsReportedContent
{
    /** @return array<string, mixed> */
    public function content(Model $model): array;
}

<?php

declare(strict_types=1);

namespace Modules\Exports\Enums;

enum ExportStatus: string
{
    case Pending    = 'pending';
    case Processing = 'processing';
    case Ready      = 'ready';
    case Failed     = 'failed';
    case Expired    = 'expired';
}

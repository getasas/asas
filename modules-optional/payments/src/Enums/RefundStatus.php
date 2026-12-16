<?php

declare(strict_types=1);

namespace Modules\Payments\Enums;

enum RefundStatus: string
{
    case Pending   = 'pending';   // reserved, or sent and the answer was lost (in doubt): payments:resolve-refund settles it
    case Succeeded = 'succeeded';
    case Failed    = 'failed';    // the gateway refused it; nothing was refunded, a new refund may be asked
}

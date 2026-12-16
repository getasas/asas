<?php

declare(strict_types=1);

namespace Modules\Commission\Events;

use Modules\Commission\Models\CommissionStatement;

/** A provider's period was closed (its documents are issued). Dispatched after the transaction. */
final class CommissionStatementClosed
{
    public function __construct(public readonly CommissionStatement $statement) {}
}

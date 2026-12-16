<?php

declare(strict_types=1);

namespace Modules\Commission\Events;

/** The close left commission entries out because no single provider could be named for them. Never silent. */
final class CommissionUnattributed
{
    /** @param  array<string, int>  $byReason  reason => number of ledger entries */
    public function __construct(public readonly int $count, public readonly array $byReason) {}
}

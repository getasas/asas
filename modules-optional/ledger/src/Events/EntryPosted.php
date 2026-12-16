<?php

declare(strict_types=1);

namespace Modules\Ledger\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Modules\Ledger\Models\LedgerEntry;

/** A new entry was written. Dispatched after the outermost commit; never on rollback or on a replay. */
final class EntryPosted implements ShouldDispatchAfterCommit
{
    public function __construct(public readonly LedgerEntry $entry) {}
}

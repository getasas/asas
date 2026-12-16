<?php

declare(strict_types=1);

namespace Modules\Wallet\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Modules\Ledger\Models\LedgerLine;
use Modules\Wallet\Models\Wallet;

/** Dispatched only after the surrounding database transaction commits; never on rollback or replay. */
final class WalletCredited implements ShouldDispatchAfterCommit
{
    public function __construct(public readonly Wallet $wallet, public readonly LedgerLine $line) {}
}

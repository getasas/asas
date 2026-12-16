<?php

declare(strict_types=1);

namespace Modules\Wallet\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Ledger\Models\LedgerAccount;

/**
 * An owner's in-app credit: a pointer to one ledger account of type customer_credit.
 * The balance is the sum of that account's lines; only WalletService posts to it.
 */
class Wallet extends Model
{
    /** Credit the platform owes the owner as in-app value. Never cash, never withdrawn. Credit-normal. */
    public const ACCOUNT_TYPE = 'customer_credit';

    /** Platform side of every wallet posting: its balance equals all credit outstanding. Debit-normal. */
    public const COUNTER_TYPE = 'credit_issued';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['owner_id' => 'integer', 'ledger_account_id' => 'integer'];
    }

    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class, 'ledger_account_id');
    }

    public function money(): Money
    {
        return $this->account->balance();
    }
}

<?php

declare(strict_types=1);

namespace Modules\Ledger\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Modules\Ledger\Platform;

/**
 * One account: owner, type, currency. Created by the Ledger only. balance_minor is kept by post() in the same
 * transaction as the lines, under the account's row lock; ledger:verify checks it against the sum of the lines.
 */
class LedgerAccount extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['owner_id' => 'integer', 'balance_minor' => 'integer'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(LedgerLine::class, 'account_id');
    }

    /** Balance on the account's normal side, as of when this row was read. */
    public function balance(): Money
    {
        return Money::ofMinor((int) $this->balance_minor, $this->currency);
    }

    /** The owning model, or a Platform for the platform's accounts. */
    public function owner(): Model|Platform|null
    {
        if ($this->owner_type === Platform::TYPE) {
            return new Platform;
        }

        $class = Relation::getMorphedModel($this->owner_type) ?? $this->owner_type;

        return class_exists($class) ? $class::query()->find($this->owner_id) : null;
    }
}

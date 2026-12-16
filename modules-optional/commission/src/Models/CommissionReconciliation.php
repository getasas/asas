<?php

declare(strict_types=1);

namespace Modules\Commission\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CommissionReconciliation extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['from_at' => 'datetime', 'to_at' => 'datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(CommissionReconciliationItem::class, 'reconciliation_id')->orderBy('id');
    }
}

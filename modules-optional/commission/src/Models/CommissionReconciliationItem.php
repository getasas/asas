<?php

declare(strict_types=1);

namespace Modules\Commission\Models;

use Illuminate\Database\Eloquent\Model;

class CommissionReconciliationItem extends Model
{
    public const MATCHED = 'matched';

    public const MISMATCH = 'mismatch';

    public const ACKNOWLEDGED = 'acknowledged';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['acknowledged_at' => 'datetime'];
    }
}

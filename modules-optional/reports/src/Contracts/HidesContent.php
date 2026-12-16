<?php

declare(strict_types=1);

namespace Modules\Reports\Contracts;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Optional, on a ReportTarget: the owner's own way to take the content out of sight and bring it back. The reports
 * module never writes another module's tables; this is the only door. Both calls must be safe to repeat (hiding what is
 * hidden, restoring what is shown, does nothing) and may throw: a decision is recorded only when the hide succeeded.
 * `$by` is the admin who decided, or null when reports hid it by itself (the auto-hide option).
 */
interface HidesContent
{
    public function hide(Model $model, ?User $by, ?string $reason): void;

    public function restore(Model $model): void;
}

<?php

declare(strict_types=1);

namespace Modules\Reports\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One user blocking another. Written only by BlockService. */
class UserBlock extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function blocked(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocked_id')->withTrashed();
    }
}

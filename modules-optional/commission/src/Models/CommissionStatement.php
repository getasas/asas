<?php

declare(strict_types=1);

namespace Modules\Commission\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Providers\Models\Provider;

class CommissionStatement extends Model
{
    use Immutable;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['period_start' => 'date', 'period_end' => 'date', 'closed_at' => 'datetime'];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(CommissionDocument::class, 'statement_id')->orderBy('id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(CommissionLine::class, 'statement_id')->orderBy('id');
    }
}

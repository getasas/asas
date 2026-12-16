<?php

declare(strict_types=1);

namespace Modules\Reviews\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReviewScore extends Model
{
    public $timestamps = false;

    protected $guarded = ['*'];

    public function criterion(): BelongsTo
    {
        return $this->belongsTo(ReviewCriterion::class, 'criterion_id');
    }
}

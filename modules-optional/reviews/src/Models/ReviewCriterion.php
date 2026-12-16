<?php

declare(strict_types=1);

namespace Modules\Reviews\Models;

use Illuminate\Database\Eloquent\Model;

/** A rating criterion of multi mode. Deactivated, never deleted: old scores and averages keep their meaning. */
class ReviewCriterion extends Model
{
    protected $table = 'review_criteria';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function name(): string
    {
        return app()->getLocale() === 'ar' ? $this->name_ar : ($this->name_en ?: $this->name_ar);
    }
}

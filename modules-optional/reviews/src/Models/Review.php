<?php

declare(strict_types=1);

namespace Modules\Reviews\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One review of a reviewed model (provider) by its author, usually after a completed source (a booking).
 * Only ReviewService writes it (fully guarded). A deleted review keeps its row (soft delete) and its dedupe key,
 * so the author cannot delete and review again.
 */
class Review extends Model
{
    use SoftDeletes;

    public const PUBLISHED = 'published';

    public const PENDING = 'pending';

    public const HIDDEN = 'hidden';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'replied_at'   => 'datetime',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function scores(): HasMany
    {
        return $this->hasMany(ReviewScore::class)->orderBy('criterion_id');
    }

    public function isPublished(): bool
    {
        return $this->status === self::PUBLISHED;
    }
}

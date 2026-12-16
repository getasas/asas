<?php

declare(strict_types=1);

namespace Modules\Offers\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A booking that used an offer. `released_at` set means the use was given back (the booking was cancelled or rejected). */
class OfferRedemption extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['released_at' => 'datetime', 'discount_minor' => 'integer'];
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }
}

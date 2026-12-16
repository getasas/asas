<?php

declare(strict_types=1);

namespace Modules\Offers\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One service an offer applies to (booking_services.id). */
class OfferService extends Model
{
    public $timestamps = false;

    protected $guarded = ['*'];

    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }
}

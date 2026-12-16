<?php

declare(strict_types=1);

namespace Modules\Bookings\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One booked service, as it was when booked (name, duration, price before VAT, VAT of the line). */
class BookingItem extends Model
{
    protected $guarded = ['*'];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}

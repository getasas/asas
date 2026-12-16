<?php

declare(strict_types=1);

namespace Modules\Bookings\Models;

use Illuminate\Database\Eloquent\Model;

/** A date (in the bookings timezone) on which the provider takes no bookings. */
class BookingDayOff extends Model
{
    protected $table = 'booking_days_off';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d'];
    }
}

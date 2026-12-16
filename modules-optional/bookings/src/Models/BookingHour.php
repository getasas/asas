<?php

declare(strict_types=1);

namespace Modules\Bookings\Models;

use Illuminate\Database\Eloquent\Model;

/** One working interval of a provider on a weekday (0 = Sunday ... 6 = Saturday), wall clock in the bookings timezone. */
class BookingHour extends Model
{
    protected $guarded = ['*'];
}

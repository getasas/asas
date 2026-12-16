<?php

declare(strict_types=1);

namespace Modules\Bookings\Models;

use Illuminate\Database\Eloquent\Model;

/** Per-provider booking settings. Only the capacity for now: how many bookings it serves at the same time. */
class BookingProviderSetting extends Model
{
    protected $primaryKey = 'provider_id';

    public $incrementing = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['capacity' => 'integer'];
    }
}

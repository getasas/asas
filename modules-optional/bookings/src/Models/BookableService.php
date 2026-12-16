<?php

declare(strict_types=1);

namespace Modules\Bookings\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Providers\Models\Provider;

/** A service a provider offers for booking: a duration and a price before VAT (integer minor units). */
class BookableService extends Model
{
    use SoftDeletes;

    protected $table = 'booking_services';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'is_active'        => 'boolean',
            'duration_minutes' => 'integer',
            'price_minor'      => 'integer',
        ];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }
}

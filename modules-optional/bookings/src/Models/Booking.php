<?php

declare(strict_types=1);

namespace Modules\Bookings\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Bookings\Enums\BookingStatus;
use Modules\Providers\Models\Provider;

/**
 * A booking of one or more services at one start time. Times are UTC. Money is integer minor units in `currency`;
 * the lines hold the price before VAT and the VAT per line, the total is the sum of the lines.
 * Only BookingFlow and the payment classes write it (the model is fully guarded).
 */
class Booking extends Model
{
    public const CANCELLED_BY_CUSTOMER = 'customer';

    public const CANCELLED_BY_PROVIDER = 'provider';

    public const CANCELLED_BY_ADMIN = 'admin';

    public const CANCELLED_BY_SYSTEM = 'system';

    /** What became of a payment that succeeded after the system cancelled the booking for want of it (column late_payment). */
    public const LATE_RESTORED = 'restored';

    public const LATE_REFUNDED = 'refunded';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'status'          => BookingStatus::class,
            'starts_at'       => 'datetime',
            'ends_at'         => 'datetime',
            'blocks_until'    => 'datetime',
            'hold_expires_at' => 'datetime',
            'requested_at'    => 'datetime',
            'accepted_at'     => 'datetime',
            'started_at'      => 'datetime',
            'completed_at'    => 'datetime',
            'cancelled_at'    => 'datetime',
            'restored_at'     => 'datetime',
            'reminded_at'     => 'datetime',
            'release_pending' => 'boolean',
        ];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(BookingItem::class)->orderBy('id');
    }

    public function isOnline(): bool
    {
        return $this->payment_mode === 'online' && $this->payment_reference !== null;
    }
}

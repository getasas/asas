<?php

declare(strict_types=1);

namespace Modules\Coupons\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Fully guarded: only CouponCheckout and CouponLedger write redemptions. */
class CouponRedemption extends Model
{
    public const PLATFORM = 'platform';

    public const PROVIDER = 'provider';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'amount_minor'   => 'integer',
            'discount_minor' => 'integer',
            'platform_minor' => 'integer',
            'posted_minor'   => 'integer',
            'confirmed_at'   => 'datetime',
            'released_at'    => 'datetime',
        ];
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class)->withTrashed();
    }
}

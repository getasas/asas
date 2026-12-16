<?php

declare(strict_types=1);

namespace Modules\Coupons\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Ledger\Support\Rounding;

/** Fully guarded: only CouponService writes the terms and CouponCheckout writes `used`. */
class Coupon extends Model
{
    use SoftDeletes;

    public const PERCENT = 'percent';

    public const FIXED = 'fixed';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'percent_bp'         => 'integer',
            'amount_minor'       => 'integer',
            'max_discount_minor' => 'integer',
            'min_amount_minor'   => 'integer',
            'max_uses'           => 'integer',
            'max_uses_per_user'  => 'integer',
            'used'               => 'integer',
            'is_active'          => 'boolean',
            'starts_at'          => 'datetime',
            'ends_at'            => 'datetime',
        ];
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(CouponRedemption::class);
    }

    /** Switched on, not deleted and inside its dates. */
    public function isLive(): bool
    {
        return $this->is_active && ! $this->trashed()
            && ($this->starts_at === null || $this->starts_at->lte(now()))
            && ($this->ends_at === null || $this->ends_at->gt(now()));
    }

    public function percentString(): ?string
    {
        return $this->percent_bp === null ? null : sprintf('%d.%02d', intdiv($this->percent_bp, 100), $this->percent_bp % 100);
    }

    /** What the code takes off an order of this amount (minor units before VAT): never more than the order. */
    public function discountFor(int $amountMinor): int
    {
        if ($this->kind === self::FIXED) {
            return min((int) $this->amount_minor, $amountMinor);
        }

        $discount = Rounding::percentOf($amountMinor, (string) $this->percentString());

        return min($discount, $this->max_discount_minor ?? $discount, $amountMinor);
    }
}

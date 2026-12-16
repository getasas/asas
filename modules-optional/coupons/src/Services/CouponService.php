<?php

declare(strict_types=1);

namespace Modules\Coupons\Services;

use App\Support\Money;
use App\Support\ProjectCurrency;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Modules\Coupons\Models\Coupon;

/** The admin's writes. The request has checked the shape of each field; this maps them to the columns. */
final class CouponService
{
    /** @param  array<string, mixed>  $data */
    public function create(array $data): Coupon
    {
        $coupon = new Coupon;
        // One use per person unless the admin says otherwise (send null for no limit).
        $this->write($coupon, $data + ['max_uses_per_user' => 1, 'is_active' => true]);

        return $coupon->refresh();
    }

    /** @param  array<string, mixed>  $data  only what changes; uses already made keep the terms they were given */
    public function update(Coupon $coupon, array $data): Coupon
    {
        $this->write($coupon, $data);

        return $coupon->refresh();
    }

    /** @param  array<string, mixed>  $data */
    private function write(Coupon $coupon, array $data): void
    {
        $values = array_intersect_key($data, array_flip(['code', 'description', 'kind', 'applies_to', 'max_uses', 'max_uses_per_user', 'is_active']));

        foreach (['starts_at', 'ends_at'] as $key) {
            if (array_key_exists($key, $data)) {
                $values[$key] = $data[$key] === null ? null : CarbonImmutable::parse($data[$key])->setTimezone(config('app.timezone'));
            }
        }

        foreach (['max_discount' => 'max_discount_minor', 'min_amount' => 'min_amount_minor', 'amount' => 'amount_minor'] as $field => $column) {
            if (array_key_exists($field, $data)) {
                $values[$column] = $data[$field] === null ? null : Money::fromMajor((string) $data[$field], ProjectCurrency::code())->minor;
            }
        }

        if (isset($data['percent'])) {
            [$whole, $fraction] = explode('.', (string) $data['percent'].'.');
            $values['percent_bp'] = (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
        }

        $coupon->forceFill($values);

        // Each kind has its own columns; the other kind's are cleared.
        if ($coupon->kind === Coupon::PERCENT) {
            $coupon->forceFill(['amount_minor' => null]);
        } else {
            $coupon->forceFill(['percent_bp' => null, 'max_discount_minor' => null]);
        }

        if ($coupon->starts_at !== null && $coupon->ends_at !== null && $coupon->ends_at->lte($coupon->starts_at)) {
            throw ValidationException::withMessages(['ends_at' => [__('The end must be after the start.')]]);
        }

        $coupon->save();
    }
}

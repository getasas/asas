<?php

declare(strict_types=1);

namespace Modules\Coupons\Services;

use App\Models\User;
use App\Support\ProjectCurrency;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Coupons\Exceptions\CouponException;
use Modules\Coupons\Models\Coupon;
use Modules\Coupons\Models\CouponRedemption;
use Modules\Coupons\Support\Code;
use Modules\Coupons\Support\CouponQuote;
use Modules\Coupons\Support\CouponTargets;

/**
 * The one way an order uses a code. quote() only reads. reserve() takes a use under a lock on the coupon; call it
 * inside the order's own transaction. release() gives the use back, retake() takes it again. Every change is
 * compare-and-set, so a repeated event changes nothing. Lock order: the order's own locks first, then the coupon,
 * then the redemption or the person's counter. Only rows that exist are locked (by their key): a locking read that
 * finds nothing locks a gap, and two orders with different codes would deadlock on MySQL.
 */
final class CouponCheckout
{
    public function __construct(private readonly CouponTargets $targets) {}

    public function funder(): string
    {
        return config('coupons.funded_by') === 'provider' ? CouponRedemption::PROVIDER : CouponRedemption::PLATFORM;
    }

    /**
     * What the code would give for an order of this amount (minor units, before VAT, after other discounts).
     *
     * @param  bool  $discounted  the order already has another discount (an offer): the stacking option decides
     */
    public function quote(string $code, User $user, ?string $target, int $amountMinor, bool $discounted = false): CouponQuote
    {
        $coupon = Coupon::query()->where('code', Code::normalize($code))->first();

        if ($coupon === null || ! $coupon->isLive()) {
            throw CouponException::invalid();
        }

        if ($coupon->applies_to !== null && $coupon->applies_to !== $target) {
            throw CouponException::wrongTarget();
        }

        if ($target !== null) {
            $this->targets->check($target);
        }

        if ($discounted && config('coupons.stacking') !== 'on') {
            throw CouponException::noStacking();
        }

        if ($amountMinor < (int) $coupon->min_amount_minor) {
            throw CouponException::belowMinimum();
        }

        if ($coupon->max_uses !== null && $coupon->used >= $coupon->max_uses) {
            throw CouponException::usedUp();
        }

        if ($coupon->max_uses_per_user !== null && $this->usesOf($coupon, $user) >= $coupon->max_uses_per_user) {
            throw CouponException::userLimit();
        }

        $discount = $coupon->discountFor($amountMinor);

        if ($discount < 1) {
            throw CouponException::notUsable();
        }

        return new CouponQuote($coupon->getKey(), $coupon->code, $target, $amountMinor, $discount);
    }

    /**
     * Take one use for an order. Calling again for the same order and code returns the same redemption.
     *
     * @param  int  $savedGrossMinor  what the customer pays less, VAT included (recorded when the platform pays)
     * @param  string|null  $funder  platform|provider when the order has no choice (a platform's own sale); null = the option
     */
    public function reserve(CouponQuote $quote, User $user, string $orderType, int $orderId, int $savedGrossMinor, string $vatRate = '0', ?string $reference = null, ?string $funder = null): CouponRedemption
    {
        return DB::transaction(function () use ($quote, $user, $orderType, $orderId, $savedGrossMinor, $vatRate, $reference, $funder): CouponRedemption {
            $coupon = Coupon::query()->whereKey($quote->couponId)->lockForUpdate()->first();
            $open   = $this->held($orderType, $orderId); // the unique active_key guards it; no lock on a missing row

            if ($open !== null) {
                if ($open->coupon_id !== $quote->couponId || $open->discount_minor !== $quote->discountMinor) {
                    throw CouponException::orderHasCode();
                }

                return $open;
            }

            if ($coupon === null || ! $coupon->isLive()) {
                throw CouponException::invalid();
            }

            // The terms may have changed since the quote: the customer must see the new price first.
            if ($coupon->discountFor($quote->amountMinor) !== $quote->discountMinor || $quote->amountMinor < (int) $coupon->min_amount_minor) {
                throw CouponException::changed();
            }

            if ($coupon->max_uses !== null && $coupon->used >= $coupon->max_uses) {
                throw CouponException::usedUp();
            }

            // The counter is read under a lock: a plain read would see the order transaction's older snapshot.
            $mine = $this->lockedCounter($coupon->getKey(), (int) $user->getKey());

            if ($coupon->max_uses_per_user !== null && $mine >= $coupon->max_uses_per_user) {
                throw CouponException::userLimit();
            }

            $funder ??= $this->funder();
            $redemption = new CouponRedemption;
            $redemption->forceFill([
                'coupon_id'      => $coupon->getKey(),
                'user_id'        => $user->getKey(),
                'code'           => $coupon->code,
                'target'         => $quote->target,
                'order_type'     => $orderType,
                'order_id'       => $orderId,
                'reference'      => $reference,
                'amount_minor'   => $quote->amountMinor,
                'discount_minor' => $quote->discountMinor,
                'funder'         => $funder,
                'platform_minor' => $funder === CouponRedemption::PLATFORM ? max(0, $savedGrossMinor) : 0,
                'posted_minor'   => 0,
                'vat_rate'       => $vatRate,
                'currency'       => ProjectCurrency::code(),
                'active_key'     => "{$orderType}:{$orderId}",
            ])->save();

            $coupon->forceFill(['used' => $coupon->used + 1])->save();
            $this->counter($coupon->getKey(), (int) $user->getKey())->increment('used');

            return $redemption;
        });
    }

    /** The use the order holds now, or null. */
    public function held(string $orderType, int $orderId): ?CouponRedemption
    {
        return CouponRedemption::query()->where('active_key', "{$orderType}:{$orderId}")->first();
    }

    /** The order's last redemption, held or given back. */
    public function latest(string $orderType, int $orderId): ?CouponRedemption
    {
        return CouponRedemption::query()->where('order_type', $orderType)->where('order_id', $orderId)->orderByDesc('id')->first();
    }

    /** Give the use back. Nothing happens when it is already given back. */
    public function release(CouponRedemption $redemption, string $reason): void
    {
        $this->locked($redemption, function (CouponRedemption $row, Coupon $coupon) use ($reason): void {
            if ($row->released_at !== null) {
                return;
            }

            $row->forceFill(['released_at' => now(), 'release_reason' => $reason, 'active_key' => null])->save();
            $coupon->forceFill(['used' => max(0, $coupon->used - 1)])->save();

            if ($row->user_id !== null) {
                $this->counter($coupon->getKey(), $row->user_id)->where('used', '>', 0)->decrement('used');
            }
        });
    }

    /**
     * The order came back (a late payment restored a booking): the use is taken again, even over the limit, because the
     * order keeps the price it was given.
     */
    public function retake(CouponRedemption $redemption): void
    {
        $this->locked($redemption, function (CouponRedemption $row, Coupon $coupon): void {
            if ($row->released_at === null || $this->held($row->order_type, $row->order_id) !== null) {
                return;
            }

            $row->forceFill(['released_at' => null, 'release_reason' => null, 'active_key' => "{$row->order_type}:{$row->order_id}"])->save();
            $coupon->forceFill(['used' => $coupon->used + 1])->save();

            if ($row->user_id !== null) {
                $this->lockedCounter($coupon->getKey(), $row->user_id);
                $this->counter($coupon->getKey(), $row->user_id)->increment('used');
            }
        });
    }

    /** The order was paid or done. Recorded once. */
    public function confirm(CouponRedemption $redemption, ?string $reference = null): void
    {
        CouponRedemption::query()->whereKey($redemption->getKey())->whereNull('confirmed_at')
            ->update(['confirmed_at' => now(), 'reference' => $reference ?? $redemption->reference]);
    }

    private function usesOf(Coupon $coupon, User $user): int
    {
        return (int) $this->counter($coupon->getKey(), (int) $user->getKey())->value('used');
    }

    private function counter(int $couponId, int $userId): Builder
    {
        return DB::table('coupon_user_uses')->where('coupon_id', $couponId)->where('user_id', $userId);
    }

    /** The person's counter, created when missing, locked until the transaction ends. Call with the coupon locked. */
    private function lockedCounter(int $couponId, int $userId): int
    {
        if (! $this->counter($couponId, $userId)->exists()) {
            DB::table('coupon_user_uses')->insertOrIgnore(['coupon_id' => $couponId, 'user_id' => $userId, 'used' => 0]);
        }

        return (int) $this->counter($couponId, $userId)->lockForUpdate()->value('used');
    }

    /** @param  Closure(CouponRedemption, Coupon): void  $change */
    private function locked(CouponRedemption $redemption, Closure $change): void
    {
        DB::transaction(function () use ($redemption, $change): void {
            $coupon = Coupon::query()->withTrashed()->whereKey($redemption->coupon_id)->lockForUpdate()->firstOrFail();
            $row    = CouponRedemption::query()->whereKey($redemption->getKey())->lockForUpdate()->firstOrFail();

            $change($row, $coupon);
        });
    }
}

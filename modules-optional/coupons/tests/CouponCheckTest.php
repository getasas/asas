<?php

declare(strict_types=1);

namespace Modules\Coupons\Tests;

use Modules\Coupons\Models\CouponRedemption;
use Modules\Coupons\Support\CouponTargets;

require_once __DIR__.'/CouponTestCase.php';

/** POST /client/coupons/check: what a code would give, and why it gives nothing. */
final class CouponCheckTest extends CouponTestCase
{
    private function check(array $data)
    {
        return $this->api('POST', '/client/coupons/check', $this->client(), $data);
    }

    public function test_a_percent_code_shows_the_discount_and_uses_nothing(): void
    {
        $coupon = $this->coupon(['percent_bp' => 1250]);

        $this->check(['code' => ' save10 ', 'amount' => '80.00'])->assertOk()
            ->assertJsonPath('data.code', 'SAVE10')->assertJsonPath('data.amount.minor', 8000)
            ->assertJsonPath('data.discount.minor', 1000)->assertJsonPath('data.total.amount', '70.00');

        $this->assertSame(0, CouponRedemption::query()->count());
        $this->assertSame(0, $coupon->refresh()->used);
    }

    public function test_the_largest_discount_and_the_order_amount_cap_it(): void
    {
        $this->coupon(['max_discount_minor' => 500]);
        $this->coupon(['code' => 'FLAT50', 'kind' => 'fixed', 'percent_bp' => null, 'amount_minor' => 5000]);

        $this->check(['code' => 'SAVE10', 'amount' => '100.00'])->assertOk()->assertJsonPath('data.discount.minor', 500);
        $this->check(['code' => 'FLAT50', 'amount' => '30.00'])->assertOk()->assertJsonPath('data.discount.minor', 3000)->assertJsonPath('data.total.minor', 0);
    }

    public function test_arabic_digits_read_as_latin_ones(): void
    {
        $this->coupon(['code' => 'EID30']);

        $this->check(['code' => 'eid٣٠', 'amount' => '10'])->assertOk()->assertJsonPath('data.code', 'EID30');
    }

    public function test_unknown_off_and_out_of_date_codes_get_one_answer(): void
    {
        $this->coupon(['code' => 'OFF', 'is_active' => false]);
        $this->coupon(['code' => 'LATER', 'starts_at' => now()->addDay()]);
        $this->coupon(['code' => 'GONE', 'ends_at' => now()->subMinute()]);
        $this->coupon(['code' => 'DELETED'])->delete();

        foreach (['NOPE', 'OFF', 'LATER', 'GONE', 'DELETED'] as $code) {
            $this->check(['code' => $code, 'amount' => '10'])->assertStatus(422)->assertJsonPath('data.error_code', 'COUPON_INVALID');
        }
    }

    public function test_the_minimum_order_and_the_total_limit(): void
    {
        $this->coupon(['code' => 'BIG', 'min_amount_minor' => 5000]);
        $this->coupon(['code' => 'FULL', 'max_uses' => 2, 'used' => 2]);

        $this->check(['code' => 'BIG', 'amount' => '49.99'])->assertStatus(422)->assertJsonPath('data.error_code', 'COUPON_MIN_AMOUNT');
        $this->check(['code' => 'BIG', 'amount' => '50.00'])->assertOk();
        $this->check(['code' => 'FULL', 'amount' => '10'])->assertStatus(409)->assertJsonPath('data.error_code', 'COUPON_USED_UP');
    }

    public function test_a_code_for_one_target_is_refused_elsewhere(): void
    {
        app(CouponTargets::class)->register('workshops');
        $this->coupon(['applies_to' => 'workshops']);

        $this->check(['code' => 'SAVE10', 'amount' => '10'])->assertStatus(422)->assertJsonPath('data.error_code', 'COUPON_WRONG_TARGET');
        $this->check(['code' => 'SAVE10', 'amount' => '10', 'target' => 'workshops'])->assertOk();
        $this->check(['code' => 'SAVE10', 'amount' => '10', 'target' => 'unknown'])->assertStatus(422);
    }

    public function test_it_needs_a_signed_in_user_and_a_proper_amount(): void
    {
        $this->coupon();

        $this->api('POST', '/client/coupons/check', null, ['code' => 'SAVE10', 'amount' => '10'])->assertUnauthorized();
        $this->check(['code' => 'SAVE10', 'amount' => 10.5])->assertStatus(422);
        $this->check(['code' => 'SAVE10', 'amount' => '0'])->assertStatus(422);
        $this->check(['code' => 'SAVE10'])->assertStatus(422);
    }
}

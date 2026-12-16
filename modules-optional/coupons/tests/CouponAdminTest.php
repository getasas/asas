<?php

declare(strict_types=1);

namespace Modules\Coupons\Tests;

use Modules\Coupons\Models\Coupon;
use Modules\Coupons\Services\CouponCheckout;

require_once __DIR__.'/CouponTestCase.php';

/** The admin's endpoints: create, change, delete, list and the uses of a coupon. */
final class CouponAdminTest extends CouponTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresAdmin();
    }

    private function admin(string $method, string $path = '', array $data = [])
    {
        return $this->api($method, '/admin/coupons'.$path, $this->superAdmin(), $data);
    }

    public function test_a_percent_coupon_is_created_with_one_use_per_person(): void
    {
        $this->admin('POST', '', ['code' => 'welcome10', 'kind' => 'percent', 'percent' => '10', 'max_discount' => '25.00', 'min_amount' => '50'])
            ->assertCreated()
            ->assertJsonPath('data.code', 'WELCOME10')->assertJsonPath('data.percent', '10.00')->assertJsonPath('data.max_discount.minor', 2500)
            ->assertJsonPath('data.min_amount.minor', 5000)->assertJsonPath('data.max_uses_per_user', 1)->assertJsonPath('data.used', 0)->assertJsonPath('data.is_active', true);

        // The same code in another case is the same code.
        $this->admin('POST', '', ['code' => 'Welcome10', 'kind' => 'percent', 'percent' => '5'])->assertStatus(422);
    }

    public function test_the_fields_of_each_kind_are_checked(): void
    {
        $this->admin('POST', '', ['code' => 'NOPERCENT', 'kind' => 'percent'])->assertStatus(422);
        $this->admin('POST', '', ['code' => 'BOTH', 'kind' => 'percent', 'percent' => '10', 'amount' => '5'])->assertStatus(422);
        $this->admin('POST', '', ['code' => 'OVER', 'kind' => 'percent', 'percent' => '101'])->assertStatus(422);
        $this->admin('POST', '', ['code' => 'ZERO', 'kind' => 'fixed', 'amount' => '0'])->assertStatus(422);
        $this->admin('POST', '', ['code' => 'a b', 'kind' => 'fixed', 'amount' => '5'])->assertStatus(422);
        $this->admin('POST', '', ['code' => 'WHERE', 'kind' => 'fixed', 'amount' => '5', 'applies_to' => 'nothing-installed'])->assertStatus(422);
        $this->admin('POST', '', ['code' => 'BACKWARDS', 'kind' => 'fixed', 'amount' => '5', 'starts_at' => '2027-02-01', 'ends_at' => '2027-01-01'])->assertStatus(422);

        $this->assertSame(0, Coupon::query()->count());
    }

    public function test_an_update_changes_only_what_is_sent_and_a_new_kind_clears_the_old_one(): void
    {
        $id = $this->coupon(['max_discount_minor' => 2000])->id;

        $this->admin('PUT', "/{$id}", ['percent' => '15'])->assertOk()->assertJsonPath('data.percent', '15.00')->assertJsonPath('data.max_discount.minor', 2000)->assertJsonPath('data.code', 'SAVE10');
        $this->admin('PUT', "/{$id}", ['kind' => 'fixed', 'amount' => '7.50'])->assertOk()
            ->assertJsonPath('data.amount.minor', 750)->assertJsonPath('data.percent', null)->assertJsonPath('data.max_discount', null);
        $this->admin('PUT', "/{$id}", ['percent' => '15'])->assertStatus(422);
        $this->admin('PUT', "/{$id}", ['is_active' => false, 'max_uses' => 5])->assertOk()->assertJsonPath('data.is_active', false)->assertJsonPath('data.max_uses', 5);
    }

    public function test_the_list_the_uses_and_delete(): void
    {
        $coupon   = $this->coupon();
        $customer = $this->client();
        $checkout = app(CouponCheckout::class);
        $checkout->reserve($checkout->quote('SAVE10', $customer, null, 10000), $customer, 'test_order', 7, 1150, '15');

        $this->admin('GET', '?code=save')->assertOk()->assertJsonPath('data.meta.total', 1)->assertJsonPath('data.items.0.used', 1);
        $this->admin('GET', "/{$coupon->id}/redemptions")->assertOk()
            ->assertJsonPath('data.items.0.order_id', 7)->assertJsonPath('data.items.0.discount.minor', 1000)
            ->assertJsonPath('data.items.0.funder', 'platform')->assertJsonPath('data.items.0.platform_amount.minor', 1150);

        $this->admin('DELETE', "/{$coupon->id}")->assertOk();
        $this->admin('GET', "/{$coupon->id}")->assertNotFound();
        $this->admin('GET', "/{$coupon->id}/redemptions")->assertOk()->assertJsonPath('data.meta.total', 1);
        $this->admin('POST', '', ['code' => 'SAVE10', 'kind' => 'fixed', 'amount' => '5'])->assertStatus(422);
    }

    public function test_a_customer_cannot_manage_coupons(): void
    {
        $this->api('GET', '/admin/coupons', $this->client())->assertForbidden();
        $this->api('POST', '/admin/coupons', null, ['code' => 'FREE'])->assertUnauthorized();
    }
}

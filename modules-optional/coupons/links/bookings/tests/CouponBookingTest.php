<?php

declare(strict_types=1);

namespace Modules\Coupons\Tests;

use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Modules\Bookings\Contracts\ServiceDiscount;
use Modules\Bookings\Contracts\ServicePricing;
use Modules\Bookings\Models\Booking;
use Modules\Bookings\Models\BookingItem;
use Modules\Bookings\Testing\BookingsHelpers;
use Modules\Coupons\CouponsServiceProvider;
use Modules\Coupons\Links\BookingCode;
use Modules\Coupons\Models\CouponRedemption;
use Modules\Coupons\Testing\CouponsHelpers;
use Modules\Ledger\AccountType;
use Modules\Ledger\Ledger;
use Modules\Ledger\Models\LedgerAccount;
use Modules\Ledger\Platform;
use Modules\Payments\Models\Payment;
use Modules\Payments\Models\PaymentDestination;
use Modules\Providers\Models\Provider;
use Tests\TestCase;

/** A code typed while booking: the price, the items, the use and its return; the platform's part when it pays. */
final class CouponBookingTest extends TestCase
{
    use BookingsHelpers, CouponsHelpers, RefreshDatabase;

    private const DAY = '2026-12-18';

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootBookings();
        config(['coupons.funded_by' => 'provider', 'coupons.stacking' => 'off']);
    }

    protected function tearDown(): void
    {
        $this->tearDownBookings();
        parent::tearDown();
    }

    private function bookWith(string $code, $customer, $provider, array $serviceIds, string $time = '10:00')
    {
        return $this->book($customer, $provider, $serviceIds, $this->at(self::DAY, $time), ['coupon_code' => $code]);
    }

    private function online(array $config = []): void
    {
        if (! class_exists(Payment::class)) {
            $this->markTestSkipped('The payments module is not installed.');
        }

        config($config + [
            'coupons.funded_by'   => 'platform',
            'bookings.payment'    => 'online',
            'payments.driver'     => 'stub',
            'payments.currency'   => 'SAR',
            'payments.return_url' => 'https://app.example.test/return',
            'payments.capture'    => 'auto',
            'payments.split'      => 'off',
        ]);
    }

    /** The customer pays a booking's payment at the stub gateway and comes back. */
    private function pay($customer, int $bookingId): void
    {
        $payment = Payment::query()->where('reference', "booking:{$bookingId}")->firstOrFail();
        $payment->forceFill(['meta' => array_merge($payment->meta ?? [], ['stub_status' => 'paid'])])->save();
        $this->api('GET', "/client/bookings/{$bookingId}", $customer)->assertOk();
    }

    public function test_without_split_payouts_the_platform_sells_for_less_and_no_provider_share_is_recorded(): void
    {
        $this->online(['bookings.commission_percent' => '20']);
        $this->coupon();
        [$provider, , $service] = $this->bookableProvider();
        $customer               = $this->client();

        $id = $this->bookWith('SAVE10', $customer, $provider, [$service->id])->assertCreated()->json('data.id');
        $this->pay($customer, $id);

        $ledger = app(Ledger::class);
        $this->assertSame(10350, $ledger->balance(new Platform, 'sales', 'SAR')->minor);
        $this->assertSame(1150, $ledger->balance(new Platform, CouponsServiceProvider::DISCOUNTS, 'SAR')->minor);
        $this->assertSame(0, LedgerAccount::query()->whereIn('type', [AccountType::EARNINGS, AccountType::COMMISSION])->count());
        $this->assertSame(0, (int) Booking::query()->findOrFail($id)->commission_minor);
    }

    public function test_with_split_payouts_the_ledger_gives_the_provider_what_it_gets_without_a_code(): void
    {
        $this->online(['payments.split' => 'on', 'bookings.commission_percent' => '20']);
        $this->coupon();
        [$provider, , $service] = $this->bookableProvider();
        $provider->forceFill(['gateway_destination_id' => 'dest_1'])->save();
        $customer = $this->client();
        $ledger   = app(Ledger::class);
        $earnings = fn (): int => $ledger->balance(PaymentDestination::query()->where('destination', 'dest_1')->firstOrFail(), AccountType::EARNINGS, 'SAR')->minor;

        // 100.00 + VAT = 115.00; the platform's part is 20.00 + 3.00; the provider gets 92.00.
        $this->pay($customer, $this->bookWith('SAVE10', $customer, $provider, [$service->id])->assertCreated()->json('data.id'));
        $this->assertSame(9200, $earnings());
        $this->assertSame(1000, $ledger->balance(new Platform, AccountType::COMMISSION, 'SAR')->minor);

        $this->pay($customer, $this->book($customer, $provider, [$service->id], $this->at(self::DAY, '12:00'))->assertCreated()->json('data.id'));
        $this->assertSame(18400, $earnings());
        $this->assertSame(3000, $ledger->balance(new Platform, AccountType::COMMISSION, 'SAR')->minor);
    }

    public function test_the_price_is_lower_and_the_item_says_why(): void
    {
        $coupon                 = $this->coupon();
        [$provider, , $service] = $this->bookableProvider();

        $this->bookWith('save10', $this->client(), $provider, [$service->id])->assertCreated()
            ->assertJsonPath('data.subtotal.minor', 9000)->assertJsonPath('data.vat.minor', 1350)->assertJsonPath('data.total.minor', 10350)
            ->assertJsonPath('data.items.0.list_price.minor', 10000)->assertJsonPath('data.items.0.discount.minor', 1000)
            ->assertJsonPath('data.items.0.pricing_ref', 'coupon:'.$coupon->id);

        $use = CouponRedemption::query()->firstOrFail();
        $this->assertSame(['booking', 1000, 'provider', 0], [$use->order_type, $use->discount_minor, $use->funder, $use->platform_minor]);
        $this->assertSame(1, $coupon->refresh()->used);
    }

    public function test_a_fixed_discount_is_shared_over_the_services_without_losing_a_halala(): void
    {
        $this->coupon(['kind' => 'fixed', 'percent_bp' => null, 'amount_minor' => 1000]);
        [$provider, , $service] = $this->bookableProvider();
        $second                 = $this->service($provider, 5000, 30, 'صبغة');

        $this->bookWith('SAVE10', $this->client(), $provider, [$service->id, $second->id])->assertCreated()->assertJsonPath('data.subtotal.minor', 14000);

        $this->assertSame([667, 333], BookingItem::query()->orderBy('id')->pluck('discount_minor')->map(fn ($v) => (int) $v)->all());
        $this->assertSame([2 => 34, 3 => 33, 4 => 33], BookingCode::share(100, [2 => 1, 3 => 1, 4 => 1]));
    }

    public function test_a_refused_code_saves_no_booking(): void
    {
        $this->coupon(['max_uses_per_user' => 1]);
        [$provider, , $service] = $this->bookableProvider();
        $customer               = $this->client();

        $this->bookWith('NOPE', $customer, $provider, [$service->id])->assertStatus(422)->assertJsonPath('data.error_code', 'COUPON_INVALID');
        $this->assertSame(0, Booking::query()->count());

        $this->bookWith('SAVE10', $customer, $provider, [$service->id])->assertCreated();
        $this->bookWith('SAVE10', $customer, $provider, [$service->id], '12:00')->assertStatus(409)->assertJsonPath('data.error_code', 'COUPON_USER_LIMIT');
        $this->assertSame(1, Booking::query()->count());
    }

    public function test_cancelling_and_rejecting_give_the_use_back(): void
    {
        $coupon                      = $this->coupon(['max_uses' => 1]);
        [$provider, $owner, $service] = $this->bookableProvider();
        $customer                    = $this->client();

        $id = $this->bookWith('SAVE10', $customer, $provider, [$service->id])->assertCreated()->json('data.id');
        $this->api('POST', "/client/bookings/{$id}/cancel", $customer)->assertOk();
        $this->assertSame(0, $coupon->refresh()->used);

        $id = $this->bookWith('SAVE10', $customer, $provider, [$service->id], '12:00')->assertCreated()->json('data.id');
        $this->api('POST', "/provider/{$provider->id}/bookings/{$id}/reject", $owner, ['reason' => 'full'])->assertOk();
        $this->assertSame(0, $coupon->refresh()->used);
        $this->assertSame(['booking_cancelled', 'booking_rejected'], CouponRedemption::query()->orderBy('id')->pluck('release_reason')->all());
    }

    public function test_an_offer_and_a_code_are_one_or_the_other_unless_the_project_allows_both(): void
    {
        $this->app->instance(ServicePricing::class, new class implements ServicePricing
        {
            public function quote(Provider $provider, Collection $services, CarbonInterface $now): array
            {
                return $services->map(fn () => new ServiceDiscount(2000, 'test:1'))->all();
            }

            public function redeem(Booking $booking, array $quote, CarbonInterface $now): void {}
        });
        $this->coupon();
        [$provider, , $service] = $this->bookableProvider();

        $this->bookWith('SAVE10', $this->client(), $provider, [$service->id])->assertStatus(422)->assertJsonPath('data.error_code', 'COUPON_NO_STACKING');

        config(['coupons.stacking' => 'on']);
        // 100.00 less the offer's 20.00, then 10% of the 80.00 left.
        $this->bookWith('SAVE10', $this->client(), $provider, [$service->id])->assertCreated()
            ->assertJsonPath('data.subtotal.minor', 7200)->assertJsonPath('data.items.0.discount.minor', 2800)->assertJsonPath('data.items.0.pricing_ref', 'test:1');
    }

    public function test_the_platform_pays_only_for_bookings_paid_in_the_app(): void
    {
        config(['coupons.funded_by' => 'platform']);
        $this->coupon();
        [$provider, , $service] = $this->bookableProvider();
        $customer               = $this->client();

        $this->bookWith('SAVE10', $customer, $provider, [$service->id])->assertStatus(422)->assertJsonPath('data.error_code', 'COUPON_NEEDS_ONLINE_PAYMENT');
        $this->api('POST', '/client/coupons/check', $customer, ['code' => 'SAVE10', 'amount' => '10', 'target' => 'bookings'])->assertStatus(422);
        $this->assertSame(0, Booking::query()->count());
    }

    public function test_a_platform_funded_discount_is_recorded_when_the_booking_is_paid(): void
    {
        $this->online();
        $this->coupon();
        [$provider, , $service] = $this->bookableProvider();
        $customer               = $this->client();

        $id      = $this->bookWith('SAVE10', $customer, $provider, [$service->id])->assertCreated()->json('data.id');
        $payment = Payment::query()->where('reference', "booking:{$id}")->firstOrFail();
        $this->assertSame(10350, $payment->amount);

        $payment->forceFill(['meta' => array_merge($payment->meta ?? [], ['stub_status' => 'paid'])])->save();
        $this->api('GET', "/client/bookings/{$id}", $customer)->assertOk();

        $use = CouponRedemption::query()->firstOrFail();
        $this->assertNotNull($use->confirmed_at);
        $this->assertSame(1150, app(Ledger::class)->balance(new Platform, CouponsServiceProvider::DISCOUNTS, 'SAR')->minor);
    }

    public function test_with_split_payments_the_provider_keeps_the_same_share_and_a_bigger_discount_is_refused(): void
    {
        $this->online(['payments.split' => 'on', 'bookings.commission_percent' => '20']);
        $this->coupon();
        [$provider, , $service] = $this->bookableProvider();
        $provider->forceFill(['gateway_destination_id' => 'dest_1'])->save();

        // 100.00 + VAT: the platform's part is 20.00 + 3.00; the code costs it 11.50 of that.
        $id = $this->bookWith('SAVE10', $this->client(), $provider, [$service->id])->assertCreated()->json('data.id');
        $this->assertSame(1150, (int) Booking::query()->findOrFail($id)->commission_minor);

        $this->coupon(['code' => 'HALF', 'percent_bp' => 5000]);
        $this->bookWith('HALF', $this->client(), $provider, [$service->id], '12:00')->assertStatus(422)->assertJsonPath('data.error_code', 'BOOKING_CODE_NOT_USABLE');
    }
}

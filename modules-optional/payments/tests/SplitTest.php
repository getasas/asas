<?php

declare(strict_types=1);

namespace Modules\Payments\Tests;

use App\Support\Money;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Enums\RefundStatus;
use Modules\Payments\Exceptions\DriverUnavailable;
use Modules\Payments\Exceptions\GatewayError;
use Modules\Payments\Exceptions\InvalidSplit;
use Modules\Payments\Exceptions\ReferenceConflict;
use Modules\Payments\Models\Payment;
use Modules\Payments\Models\PaymentSplit;
use Modules\Payments\Services\GatewayManager;
use Modules\Payments\Services\PaymentService;
use Modules\Payments\Support\PaymentResult;

require_once __DIR__.'/PaymentsTestCase.php';

/** payments.split = on: the split is checked and frozen at creation, sent to Tap, and taken back pro rata on refund. */
final class SplitTest extends PaymentsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['payments.split' => 'on']);
    }

    private function service(): PaymentService
    {
        return app(PaymentService::class);
    }

    private static function sar(int $minor): Money
    {
        return Money::ofMinor($minor, 'SAR');
    }

    /** @return list<array{destination: string, amount: Money}> */
    private static function split(array $shares, string $currency = 'SAR'): array
    {
        return array_map(fn ($destination, $minor) => ['destination' => (string) $destination, 'amount' => Money::ofMinor($minor, $currency)], array_keys($shares), array_values($shares));
    }

    /** A paid stub payment of 100.00 SAR: vendor A 33.33, vendor B 50.00, the platform keeps 16.67. */
    private function paidSplit(string $reference = 'order-1'): Payment
    {
        $payment = $this->service()->create(self::sar(10000), $reference, $this->user, null, [], self::split(['dest_A' => 3333, 'dest_B' => 5000]));
        $payment->forceFill(['status' => PaymentStatus::Paid])->save();

        return $payment;
    }

    /** @return array<string, int> destination => refunded minor units */
    private function refunded(Payment $payment): array
    {
        return $payment->splits()->orderBy('destination')->pluck('refunded_amount', 'destination')->map(fn ($v) => (int) $v)->all();
    }

    public function test_boot_refuses_split_with_a_gateway_that_cannot_split_and_names_the_reason(): void
    {
        config(['payments.driver' => 'moyasar']);
        $errors = implode(' ', GatewayManager::configErrors());
        $this->assertStringContainsString('payouts only', $errors);
        $this->assertStringContainsString('PAYMENTS_DRIVER=tap', $errors);

        config(['payments.driver' => 'hyperpay']);
        $this->assertStringContainsString('until HyperPay confirms', implode(' ', GatewayManager::configErrors()));

        config(['payments.driver' => 'paytabs']);
        $this->assertNotSame([], GatewayManager::configErrors());

        config(['payments.driver' => 'tap']);
        $this->assertSame([], GatewayManager::configErrors());

        config(['payments.split' => 'yes']);
        $this->assertStringContainsString('PAYMENTS_SPLIT must be off or on', implode(' ', GatewayManager::configErrors()));
    }

    public function test_the_split_is_required_when_on_and_refused_when_off(): void
    {
        try {
            $this->service()->create(self::sar(10000), 'no-split', $this->user);
            $this->fail('A payment without a split must be refused when split is on.');
        } catch (InvalidSplit) {
        }

        $platformOnly = $this->service()->create(self::sar(10000), 'platform-only', $this->user, null, [], []);
        $this->assertSame(0, $platformOnly->splits()->count());

        config(['payments.split' => 'off']);
        $this->expectException(InvalidSplit::class);
        $this->service()->create(self::sar(10000), 'split-when-off', $this->user, null, [], self::split(['dest_A' => 100]));
    }

    public function test_a_bad_split_is_refused_and_nothing_is_stored(): void
    {
        $bad = [
            'over the amount'   => self::split(['dest_A' => 6000, 'dest_B' => 4001]),
            'zero'              => self::split(['dest_A' => 0]),
            'negative'          => [['destination' => 'dest_A', 'amount' => self::sar(-5)]],
            'duplicate'         => [['destination' => 'dest_A', 'amount' => self::sar(100)], ['destination' => 'dest_A', 'amount' => self::sar(100)]],
            'another currency'  => self::split(['dest_A' => 100], 'USD'),
            'missing amount'    => [['destination' => 'dest_A']],
            'empty destination' => [['destination' => '', 'amount' => self::sar(100)]],
        ];

        foreach ($bad as $case => $split) {
            try {
                $this->service()->create(self::sar(10000), 'bad-'.md5($case), $this->user, null, [], $split);
                $this->fail("Split refused: {$case}");
            } catch (InvalidSplit) {
            }
        }

        $this->assertSame(0, Payment::query()->count());
        $this->assertSame(0, PaymentSplit::query()->count());
    }

    public function test_the_split_is_stored_and_frozen_by_the_reference(): void
    {
        $payment = $this->service()->create(self::sar(10000), 'order-f', $this->user, null, [], self::split(['dest_B' => 5000, 'dest_A' => 3333]));

        $this->assertSame(['dest_A' => 3333, 'dest_B' => 5000], $payment->splits()->orderBy('destination')->pluck('amount', 'destination')->map(fn ($v) => (int) $v)->all());

        $again = $this->service()->create(self::sar(10000), 'order-f', $this->user, null, [], self::split(['dest_A' => 3333, 'dest_B' => 5000]));
        $this->assertSame($payment->getKey(), $again->getKey());

        $this->expectException(ReferenceConflict::class);
        $this->service()->create(self::sar(10000), 'order-f', $this->user, null, [], self::split(['dest_A' => 3333, 'dest_B' => 4000]));
    }

    public function test_tap_charge_carries_the_destinations_in_major_units(): void
    {
        config(['payments.driver' => 'tap']);
        Http::fakeSequence('api.tap.company/*')
            ->push(['id' => 'chg_s', 'status' => 'INITIATED', 'transaction' => ['url' => 'https://tap.test/pay/chg_s']])
            ->push(['id' => 'chg_k', 'status' => 'INITIATED', 'transaction' => ['url' => 'https://tap.test/pay/chg_k']]);

        $this->service()->create(self::sar(10000), 'order-tap', $this->user, null, [], self::split(['dest_A' => 3333, 'dest_B' => 5000]));
        config(['project.currency' => 'KWD']); // a three-decimal project currency (payments take only the project's)
        $this->service()->create(Money::ofMinor(12345, 'KWD'), 'order-kwd', $this->user, null, [], self::split(['dest_K' => 1005], 'KWD'));

        Http::assertSent(fn (Request $r) => $r->url()                                                                === 'https://api.tap.company/v2/charges' && $r['amount'] === '100.00'
                                                                                                                                                              && $r['destinations'] === ['destination' => [
                                                                                                   ['id' => 'dest_A', 'amount' => '33.33', 'currency' => 'SAR'],
                                                                                                   ['id' => 'dest_B', 'amount' => '50.00', 'currency' => 'SAR'],
                                                                                               ]]);

        Http::assertSent(fn (Request $r) => $r['amount'] === '12.345'
            && $r['destinations']                        === ['destination' => [['id' => 'dest_K', 'amount' => '1.005', 'currency' => 'KWD']]]);
    }

    public function test_a_charge_tap_refuses_leaves_no_payment_or_split_and_the_reference_can_be_retried(): void
    {
        config(['payments.driver' => 'tap']);
        Http::fakeSequence('api.tap.company/*')
            ->push(['errors' => [['code' => '1108', 'description' => 'Invalid destination']]], 400)
            ->push(['id' => 'chg_ok', 'status' => 'INITIATED', 'transaction' => ['url' => 'https://tap.test/pay/chg_ok']]);

        try {
            $this->service()->create(self::sar(10000), 'order-r', $this->user, null, [], self::split(['dest_X' => 1000]));
            $this->fail('Tap refused the charge.');
        } catch (GatewayError) {
        }

        $this->assertSame(0, Payment::query()->count());
        $this->assertSame(0, PaymentSplit::query()->count());

        $payment = $this->service()->create(self::sar(10000), 'order-r', $this->user, null, [], self::split(['dest_A' => 1000]));
        $this->assertSame('chg_ok', $payment->gateway_reference);
        $this->assertSame(1, $payment->splits()->count());
    }

    public function test_a_split_payment_needs_the_split_feature_tested_in_production(): void
    {
        config(['payments.driver' => 'tap', 'payments.tested' => 'tap:pay']);
        $this->app['env'] = 'production';

        try {
            $this->service()->create(self::sar(10000), 'order-p', $this->user, null, [], self::split(['dest_A' => 1000]));
            $this->fail('A split payment must be refused until tap:split is listed.');
        } catch (DriverUnavailable $e) {
            $this->assertStringContainsString('tap:split', (string) $e->context['reason']);
        }

        $this->assertSame(0, Payment::query()->count());
    }

    public function test_refunds_are_taken_back_pro_rata_and_the_last_one_empties_every_destination(): void
    {
        $payment = $this->paidSplit();

        $first = $this->service()->refund($payment, 'rf-1', self::sar(1000));

        $this->assertSame(RefundStatus::Succeeded, $first->status);
        // 1000 * 3333 / 10000 = 333.3 -> 333; 1000 * 5000 / 10000 = 500; the platform gives back 167
        $this->assertEquals([['destination' => 'dest_A', 'amount' => 333], ['destination' => 'dest_B', 'amount' => 500]], $first->splits);
        $this->assertSame(['dest_A' => 333, 'dest_B' => 500], $this->refunded($payment));

        $this->service()->refund($payment, 'rf-2', self::sar(1000));
        $this->assertSame(['dest_A' => 666, 'dest_B' => 1000], $this->refunded($payment));

        $last = $this->service()->refund($payment, 'rf-3'); // the rest: 8000
        $this->assertEquals([['destination' => 'dest_A', 'amount' => 2667], ['destination' => 'dest_B', 'amount' => 4000]], $last->splits);
        $this->assertSame(['dest_A' => 3333, 'dest_B' => 5000], $this->refunded($payment));
        $this->assertSame(PaymentStatus::Refunded, $payment->refresh()->status);
    }

    public function test_a_refund_split_can_be_given_and_is_checked(): void
    {
        $payment = $this->paidSplit();

        $refund = $this->service()->refund($payment, 'rf-o', self::sar(2000), null, self::split(['dest_B' => 2000]));
        $this->assertEquals([['destination' => 'dest_B', 'amount' => 2000]], $refund->splits);
        $this->assertSame(['dest_A' => 0, 'dest_B' => 2000], $this->refunded($payment));

        $refused = [
            'more than the destination has left' => [self::sar(4000), self::split(['dest_B' => 3001])],
            'unknown destination'                => [self::sar(100), self::split(['dest_Z' => 100])],
            'more than the refund'               => [self::sar(100), self::split(['dest_A' => 200])],
            'platform part over what it has'     => [self::sar(1700), []], // the platform has 1667 left
        ];

        foreach ($refused as $case => [$amount, $split]) {
            try {
                $this->service()->refund($payment, 'rf-bad-'.md5($case), $amount, null, $split);
                $this->fail("Refund split refused: {$case}");
            } catch (InvalidSplit) {
            }
        }

        $this->assertSame(1, $payment->refunds()->count());
    }

    public function test_a_failed_refund_gives_nothing_back_to_the_destinations(): void
    {
        $payment = $this->paidSplit();
        $payment->forceFill(['meta' => ['stub_refund' => 'refused']])->save();

        try {
            $this->service()->refund($payment, 'rf-f', self::sar(1000));
        } catch (GatewayError) {
        }

        $this->assertSame(['dest_A' => 0, 'dest_B' => 0], $this->refunded($payment));
        $this->assertSame(0, (int) $payment->refresh()->refunded_amount);
    }

    public function test_tap_refund_sends_the_destinations_shares(): void
    {
        config(['payments.driver' => 'tap']);
        Http::fake([
            'api.tap.company/v2/charges' => Http::response(['id' => 'chg_rf', 'status' => 'INITIATED', 'transaction' => ['url' => 'https://tap.test/pay/chg_rf']]),
            'api.tap.company/v2/refunds' => Http::response(['id' => 're_1', 'status' => 'REFUNDED', 'amount' => 10, 'currency' => 'SAR']),
        ]);

        $payment = $this->service()->create(self::sar(10000), 'order-tr', $this->user, null, [], self::split(['dest_A' => 3333, 'dest_B' => 5000]));
        $payment->forceFill(['status' => PaymentStatus::Paid])->save();

        $refund = $this->service()->refund($payment, 'rf-tap', self::sar(1000));

        $this->assertSame(RefundStatus::Succeeded, $refund->status);
        $this->assertSame('re_1', $refund->gateway_refund_id);

        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.tap.company/v2/refunds'
            && $r['charge_id']                        === 'chg_rf' && $r['amount'] === '10.00' && $r['currency'] === 'SAR'
            && $r['reference']                        === ['merchant' => 'rf-tap']
            && $r['destinations']                     === ['destination' => [
                ['id' => 'dest_A', 'amount' => '3.33', 'currency' => 'SAR'],
                ['id' => 'dest_B', 'amount' => '5.00', 'currency' => 'SAR'],
            ]]);
    }

    public function test_with_no_commission_the_rounding_goes_to_the_destinations(): void
    {
        $payment = $this->service()->create(self::sar(10000), 'order-z', $this->user, null, [], self::split(['dest_A' => 5000, 'dest_B' => 5000]));
        $payment->forceFill(['status' => PaymentStatus::Paid])->save();

        // 33 * 5000 / 10000 = 16.5 each; the platform has nothing, so one destination gives the extra unit
        $refund = $this->service()->refund($payment, 'rf-z', self::sar(33));

        $this->assertSame(RefundStatus::Succeeded, $refund->status);
        $this->assertEquals([['destination' => 'dest_A', 'amount' => 17], ['destination' => 'dest_B', 'amount' => 16]], $refund->splits);
    }

    public function test_a_small_commission_across_many_partial_refunds_ends_in_a_full_refund(): void
    {
        // 100.00: A 49.50, B 49.50, the platform keeps 1.00 (100 minor units)
        $payment = $this->service()->create(self::sar(10000), 'order-m', $this->user, null, [], self::split(['dest_A' => 4950, 'dest_B' => 4950]));
        $payment->forceFill(['status' => PaymentStatus::Paid])->save();

        $platformTotal = 0;

        for ($i = 1; $i <= 120; $i++) { // 3 each: shares 1 and 1, the platform gives 1 until it has nothing left
            $refund = $this->service()->refund($payment, "rf-m-{$i}", self::sar(3));
            $this->assertSame(RefundStatus::Succeeded, $refund->status, "refund {$i}");

            $shares = array_sum(array_column($refund->splits, 'amount'));
            $this->assertLessThanOrEqual(3, $shares);
            $platformTotal += 3 - $shares;
        }

        $this->assertSame(100, $platformTotal); // exactly what the platform had, never more

        $this->service()->refund($payment, 'rf-m-last');

        $this->assertSame(['dest_A' => 4950, 'dest_B' => 4950], $this->refunded($payment));
        $this->assertSame(PaymentStatus::Refunded, $payment->refresh()->status);
        $this->assertSame(10000, (int) $payment->refunded_amount);
    }

    public function test_a_dashboard_refund_on_a_split_payment_is_flagged_and_later_refunds_still_work(): void
    {
        $payment = $this->paidSplit(); // the platform has 16.67

        // 20.00 refunded in the Tap dashboard: split unknown, counted against the platform (16.67 - 20.00 < 0)
        $this->service()->apply($payment, new PaymentResult(PaymentStatus::Paid, refundedMinor: 2000));

        $payment->refresh();
        $this->assertTrue($payment->meta['split_refund_unknown']);
        $this->assertSame(2000, (int) $payment->refunded_amount);

        $chosen = $this->service()->refund($payment, 'rf-d1', self::sar(1000), null, self::split(['dest_B' => 1000]));
        $this->assertSame(RefundStatus::Succeeded, $chosen->status);

        $proRata = $this->service()->refund($payment, 'rf-d2', self::sar(1000)); // the platform has nothing: all from the destinations
        $this->assertSame(1000, array_sum(array_column($proRata->splits, 'amount')));

        $this->expectException(InvalidSplit::class);
        $this->service()->refund($payment, 'rf-d3', self::sar(100), null, []); // the platform part over what it has
    }

    public function test_a_pending_tap_refund_is_settled_by_looking_it_up(): void
    {
        config(['payments.driver' => 'tap']);
        Http::fake([
            'api.tap.company/v2/charges'      => Http::response(['id' => 'chg_l', 'status' => 'INITIATED', 'transaction' => ['url' => 'https://tap.test/pay/chg_l']]),
            'api.tap.company/v2/refunds'      => Http::response(['id' => 're_l', 'status' => 'INITIATED']),
            'api.tap.company/v2/refunds/re_l' => Http::sequence()->push(['id' => 're_l', 'status' => 'PENDING'])->push(['id' => 're_l', 'status' => 'REFUNDED']),
        ]);

        $payment = $this->service()->create(self::sar(10000), 'order-l', $this->user, null, [], self::split(['dest_A' => 3333, 'dest_B' => 5000]));
        $payment->forceFill(['status' => PaymentStatus::Paid])->save();

        $refund = $this->service()->refund($payment, 'rf-l', self::sar(1000));
        $this->assertSame(RefundStatus::Pending, $refund->status);
        $this->assertSame('re_l', $refund->gateway_refund_id);

        $this->assertSame(RefundStatus::Pending, $this->service()->resolveRefund($refund->refresh())->status);
        $this->assertSame(RefundStatus::Succeeded, $this->service()->resolveRefund($refund->refresh())->status);

        $this->assertSame(['dest_A' => 333, 'dest_B' => 500], $this->refunded($payment));
        $this->assertSame(1000, (int) $payment->refresh()->refunded_amount);
        Http::assertSent(fn (Request $r) => $r->method() === 'GET' && $r->url() === 'https://api.tap.company/v2/refunds/re_l');
    }

    public function test_a_refund_nothing_can_look_up_is_settled_by_hand(): void
    {
        $payment = $this->paidSplit();
        $payment->forceFill(['meta' => ['stub_refund' => 'timeout']])->save();

        $refund = $this->service()->refund($payment, 'rf-h', self::sar(1000)); // in doubt, no gateway id
        $this->assertSame(RefundStatus::Pending, $refund->status);

        $this->artisan('payments:resolve-refund', ['refund' => $refund->getKey(), '--succeeded' => true, '--failed' => true])->assertFailed();
        $this->artisan('payments:resolve-refund', ['refund' => $refund->getKey(), '--succeeded' => true])->assertSuccessful();

        $this->assertSame(RefundStatus::Succeeded, $refund->refresh()->status);
        $this->assertSame(['dest_A' => 333, 'dest_B' => 500], $this->refunded($payment));
        $this->assertSame(PaymentStatus::PartiallyRefunded, $payment->refresh()->status);

        $this->artisan('payments:resolve-refund', ['refund' => $refund->getKey(), '--failed' => true])->assertFailed(); // already settled

        $second = $this->service()->refund($payment, 'rf-h2', self::sar(1000));
        $this->artisan('payments:resolve-refund', ['refund' => $second->getKey(), '--failed' => true])->assertSuccessful();
        $this->assertSame(RefundStatus::Failed, $second->refresh()->status);
        $this->assertSame(1000, (int) $payment->refresh()->refunded_amount);
    }

    public function test_tap_refund_statuses_map_to_ours(): void
    {
        config(['payments.split' => 'off']);
        Http::fakeSequence('api.tap.company/v2/refunds')
            ->push(['id' => 're_p', 'status' => 'PENDING'])
            ->push(['id' => 're_f', 'status' => 'FAILED']);

        $payment = $this->makePayment('tap', 'chg_m', 5000, 'SAR', 'paid');

        $pending = $this->service()->refund($payment, 'rf-p', self::sar(100));
        $this->assertSame(RefundStatus::Pending, $pending->status);
        $this->assertSame('re_p', $pending->gateway_refund_id);
        $this->assertNull($pending->splits);

        $pending->forceFill(['status' => RefundStatus::Failed])->save(); // let the next one through

        $failed = $this->service()->refund($payment, 'rf-f2', self::sar(100));
        $this->assertSame(RefundStatus::Failed, $failed->status);
    }
}

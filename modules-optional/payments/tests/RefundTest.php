<?php

declare(strict_types=1);

namespace Modules\Payments\Tests;

use App\Support\Money;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Modules\Payments\Enums\Feature;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Enums\RefundStatus;
use Modules\Payments\Events\PaymentRefunded;
use Modules\Payments\Events\RefundInDoubt;
use Modules\Payments\Exceptions\DriverUnavailable;
use Modules\Payments\Exceptions\GatewayError;
use Modules\Payments\Exceptions\ReferenceConflict;
use Modules\Payments\Exceptions\RefundNotAllowed;
use Modules\Payments\Models\Payment;
use Modules\Payments\Models\PaymentRefund;
use Modules\Payments\Services\GatewayManager;
use Modules\Payments\Services\PaymentService;
use Modules\Payments\Support\PaymentResult;

require_once __DIR__.'/PaymentsTestCase.php';

/** Refunds through the stub driver: reserve, call, settle; in doubt and resolve; refunds seen at the gateway. */
final class RefundTest extends PaymentsTestCase
{
    private function service(): PaymentService
    {
        return app(PaymentService::class);
    }

    /** @param array<string, mixed> $meta */
    private function paid(array $meta = [], int $amount = 5000): Payment
    {
        $payment = $this->makePayment('stub', 'gw_'.uniqid(), $amount, 'SAR', 'paid');
        $payment->forceFill(['meta' => $meta ?: null])->save();

        return $payment;
    }

    private function stubCalls(string $reference): int
    {
        return (int) Cache::get('payments.stub.refund_calls.'.$reference, 0);
    }

    public function test_full_refund_succeeds_once_and_the_same_reference_never_calls_the_gateway_again(): void
    {
        Event::fake([PaymentRefunded::class]);
        $payment = $this->paid();

        $refund = $this->service()->refund($payment, 'rf-full', null, 'Customer asked');
        $again  = $this->service()->refund($payment, 'rf-full');

        $this->assertSame(RefundStatus::Succeeded, $refund->status);
        $this->assertSame($refund->getKey(), $again->getKey());
        $this->assertSame(1, $this->stubCalls('rf-full'));
        $this->assertSame(5000, $refund->amount);
        $payment->refresh();
        $this->assertSame(PaymentStatus::Refunded, $payment->status);
        $this->assertSame(5000, $payment->refunded_amount);
        Event::assertDispatchedTimes(PaymentRefunded::class, 1);
    }

    public function test_partial_refunds_add_up_and_stop_at_the_amount(): void
    {
        $payment = $this->paid();

        $this->service()->refund($payment, 'rf-p1', Money::ofMinor(2000, 'SAR'));
        $this->assertSame(PaymentStatus::PartiallyRefunded, $payment->refresh()->status);

        try {
            $this->service()->refund($payment, 'rf-p2', Money::ofMinor(3001, 'SAR'));
            $this->fail('A refund above what is left must be refused.');
        } catch (RefundNotAllowed) {
            $this->assertSame(0, $this->stubCalls('rf-p2'));
        }

        $rest = $this->service()->refund($payment, 'rf-p3'); // all that is left
        $this->assertSame(3000, $rest->amount);
        $this->assertSame(PaymentStatus::Refunded, $payment->refresh()->status);

        $this->expectException(RefundNotAllowed::class);
        $this->service()->refund($payment, 'rf-p4', Money::ofMinor(1, 'SAR'));
    }

    public function test_unpaid_payment_other_currency_and_reused_reference_are_refused(): void
    {
        $payment = $this->paid();
        $this->service()->refund($payment, 'rf-c1', Money::ofMinor(1000, 'SAR'));

        foreach ([
            fn () => $this->service()->refund($this->makePayment('stub', 'gw_pending'), 'rf-c2'),
            fn () => $this->service()->refund($payment, 'rf-c3', Money::ofMinor(1000, 'USD')),
        ] as $call) {
            try {
                $call();
                $this->fail('Expected RefundNotAllowed.');
            } catch (RefundNotAllowed) {
            }
        }

        $this->expectException(ReferenceConflict::class);
        $this->service()->refund($payment, 'rf-c1', Money::ofMinor(999, 'SAR'));
    }

    public function test_a_refused_refund_is_failed_and_a_new_one_may_be_asked(): void
    {
        $payment = $this->paid(['stub_refund' => 'refused']);

        try {
            $this->service()->refund($payment, 'rf-no');
            $this->fail('A refused refund must raise.');
        } catch (GatewayError) {
        }

        $failed = PaymentRefund::query()->where('reference', 'rf-no')->firstOrFail();
        $this->assertSame(RefundStatus::Failed, $failed->status);
        $this->assertNotNull($failed->error);
        $this->assertSame(PaymentStatus::Paid, $payment->refresh()->status);
        $this->assertSame(0, $payment->refunded_amount);

        $payment->forceFill(['meta' => null])->save();
        $this->assertSame(RefundStatus::Succeeded, $this->service()->refund($payment, 'rf-yes')->status);
    }

    public function test_a_refund_without_an_answer_stays_pending_blocks_others_and_is_resolved_from_the_gateway(): void
    {
        Event::fake([RefundInDoubt::class, PaymentRefunded::class]);
        $payment = $this->paid(['stub_refund' => 'timeout']);

        $refund = $this->service()->refund($payment, 'rf-doubt', Money::ofMinor(2000, 'SAR'));

        $this->assertSame(RefundStatus::Pending, $refund->status);
        Event::assertDispatched(RefundInDoubt::class);

        try {
            $this->service()->refund($payment, 'rf-other', Money::ofMinor(1000, 'SAR'));
            $this->fail('A second refund while one is in doubt must be refused.');
        } catch (RefundNotAllowed $e) {
            $this->assertSame(409, $e->httpStatus);
        }

        // The gateway did take it: resolve marks it succeeded.
        $payment->forceFill(['meta' => ['stub_refunded' => 2000]])->save();
        $this->artisan('payments:resolve-refund', ['--minutes' => 0])->assertSuccessful();

        $this->assertSame(RefundStatus::Succeeded, $refund->refresh()->status);
        $this->assertSame(PaymentStatus::PartiallyRefunded, $payment->refresh()->status);
        $this->assertSame(2000, $payment->refunded_amount);
        Event::assertDispatchedTimes(PaymentRefunded::class, 1);
        $this->assertSame(0, PaymentRefund::query()->where('source', PaymentRefund::SOURCE_GATEWAY)->count());
    }

    public function test_an_in_doubt_refund_the_gateway_never_took_is_failed(): void
    {
        $payment = $this->paid(['stub_refund' => 'timeout']);
        $refund  = $this->service()->refund($payment, 'rf-lost');

        $payment->forceFill(['meta' => ['stub_refunded' => 0]])->save();
        $this->artisan('payments:resolve-refund', ['refund' => $refund->getKey()])->assertSuccessful();

        $this->assertSame(RefundStatus::Failed, $refund->refresh()->status);
        $this->assertSame(PaymentStatus::Paid, $payment->refresh()->status);
    }

    public function test_a_refund_the_gateway_does_not_report_stays_pending(): void
    {
        $payment = $this->paid(['stub_refund' => 'timeout']);
        $refund  = $this->service()->refund($payment, 'rf-unknown');

        $this->artisan('payments:resolve-refund', ['--minutes' => 0])->assertFailed();
        $this->assertSame(RefundStatus::Pending, $refund->refresh()->status);
    }

    public function test_refunds_made_at_the_gateway_are_recorded_once_and_ours_are_not_counted_twice(): void
    {
        Event::fake([PaymentRefunded::class]);
        $payment = $this->paid();

        $this->service()->refund($payment, 'rf-ours', Money::ofMinor(1000, 'SAR'));

        // The gateway now reports 3000 refunded in total: 1000 is ours, 2000 was done in its dashboard.
        $this->service()->apply($payment, new PaymentResult(PaymentStatus::Paid, null, null, null, [], 3000));
        $this->service()->apply($payment, new PaymentResult(PaymentStatus::Paid, null, null, null, [], 3000)); // replay

        $gateway = PaymentRefund::query()->where('source', PaymentRefund::SOURCE_GATEWAY)->get();
        $this->assertCount(1, $gateway);
        $this->assertSame(2000, $gateway->first()->amount);
        $this->assertSame(3000, $payment->refresh()->refunded_amount);
        Event::assertDispatchedTimes(PaymentRefunded::class, 2);

        // A plain "refunded" status without an amount means all of it.
        $this->service()->apply($payment, new PaymentResult(PaymentStatus::Refunded));
        $this->assertSame(PaymentStatus::Refunded, $payment->refresh()->status);
        $this->assertSame(5000, $payment->refunded_amount);
    }

    public function test_a_refund_webhook_for_a_payment_we_thought_pending_pays_it_first(): void
    {
        $payment = $this->makePayment('stub', 'gw_late');
        $body    = json_encode(['id' => 'ev_rf', 'payment' => 'gw_late', 'status' => 'refunded']);

        $this->webhook('stub', $body, ['x-stub-signature' => hash_hmac('sha256', $body, (string) config('app.key'))])->assertOk();

        $payment->refresh();
        $this->assertSame(PaymentStatus::Refunded, $payment->status);
        $this->assertNotNull($payment->paid_at);
        $this->assertSame(1, $payment->refunds()->where('source', PaymentRefund::SOURCE_GATEWAY)->count());
    }

    public function test_refunds_are_gated_per_driver_and_feature_in_production(): void
    {
        config(['payments.drivers.moyasar.tested' => true, 'payments.tested' => '']);
        $this->app['env'] = 'production';
        $manager          = app(GatewayManager::class);

        $this->assertSame('moyasar', $manager->driver('moyasar')->name()); // the old flag still counts for pay

        try {
            $manager->driver('moyasar', Feature::Refund);
            $this->fail('Refund must be refused until moyasar:refund is listed.');
        } catch (DriverUnavailable) {
        }

        config(['payments.drivers.moyasar.tested' => false, 'payments.tested' => 'moyasar:pay, moyasar:refund']);
        $this->assertSame('moyasar', $manager->driver('moyasar', Feature::Refund)->name());
        $this->assertTrue(GatewayManager::isTested('moyasar', Feature::Pay));
    }
}

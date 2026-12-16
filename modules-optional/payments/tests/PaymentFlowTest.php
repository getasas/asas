<?php

declare(strict_types=1);

namespace Modules\Payments\Tests;

use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Events\PaymentFailed;
use Modules\Payments\Events\PaymentPaid;
use Modules\Payments\Exceptions\DriverUnavailable;
use Modules\Payments\Exceptions\ReferenceConflict;
use Modules\Payments\Exceptions\ReferenceTooLong;
use Modules\Payments\Models\Payment;
use Modules\Payments\Models\PaymentEvent;
use Modules\Payments\Services\PaymentService;
use Modules\Payments\Support\PaymentResult;

require_once __DIR__.'/PaymentsTestCase.php';

final class PaymentFlowTest extends PaymentsTestCase
{
    private function stubHook(string $eventId, string $gatewayRef, string $status): array
    {
        $body = json_encode(['id' => $eventId, 'payment' => $gatewayRef, 'status' => $status]);

        return [$body, ['x-stub-signature' => hash_hmac('sha256', $body, (string) config('app.key'))]];
    }

    public function test_stub_is_refused_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->assertTrue(app()->isProduction());
        $this->expectException(DriverUnavailable::class);
        $this->manager()->driver('stub');
    }

    public function test_stub_webhook_route_is_refused_in_production(): void
    {
        $this->app['env'] = 'production';
        [$body, $headers] = $this->stubHook('e1', 'gw_1', 'paid');

        $this->webhook('stub', $body, $headers)->assertStatus(503);
    }

    public function test_a_real_driver_is_refused_in_production_until_marked_tested(): void
    {
        $this->app['env'] = 'production';

        try {
            $this->manager()->driver('stripe');
            $this->fail('DriverUnavailable expected');
        } catch (DriverUnavailable) {
            // expected
        }

        config(['payments.drivers.stripe.tested' => true]);
        $this->assertSame('stripe', $this->manager()->driver('stripe')->name());
    }

    public function test_unknown_driver_is_unavailable(): void
    {
        $this->expectException(DriverUnavailable::class);
        $this->manager()->driver('paypal');
    }

    public function test_stub_flow_paid_by_signed_webhook(): void
    {
        Event::fake([PaymentPaid::class]);
        $payment          = app(PaymentService::class)->create(Money::ofMinor(5000, 'SAR'), 'order-1', $this->user);
        [$body, $headers] = $this->stubHook('e1', $payment->gateway_reference, 'paid');

        $this->webhook('stub', $body, $headers)->assertOk()->assertJsonPath('data.result', 'processed');

        $payment->refresh();
        $this->assertSame(PaymentStatus::Paid, $payment->status);
        $this->assertNotNull($payment->paid_at);
        Event::assertDispatchedTimes(PaymentPaid::class, 1);
    }

    public function test_bad_signature_returns_400_and_changes_nothing(): void
    {
        $payment = $this->makePayment('stub', 'stub_x');
        [$body]  = $this->stubHook('e1', 'stub_x', 'paid');

        $this->webhook('stub', $body, ['x-stub-signature' => 'forged'])->assertStatus(400);

        $this->assertSame(PaymentStatus::Pending, $payment->refresh()->status);
        $this->assertSame(0, PaymentEvent::query()->count());
    }

    public function test_the_same_webhook_twice_is_applied_once(): void
    {
        $fired = 0;
        Event::listen(PaymentPaid::class, function () use (&$fired) {
            $fired++;
        });
        $payment          = $this->makePayment('stub', 'stub_x');
        [$body, $headers] = $this->stubHook('e1', 'stub_x', 'paid');

        $this->webhook('stub', $body, $headers)->assertJsonPath('data.result', 'processed');
        $this->webhook('stub', $body, $headers)->assertOk()->assertJsonPath('data.result', 'duplicate');

        $this->assertSame(1, $fired);
        $this->assertSame(1, PaymentEvent::query()->count());
        $this->assertSame(PaymentStatus::Paid, $payment->refresh()->status);
    }

    public function test_a_real_gateway_webhook_never_sets_the_status_by_itself(): void
    {
        // Signed webhook says paid, the gateway says unpaid: the payment stays pending.
        $payment = $this->makePayment('stripe', 'cs_1', 5000);
        Http::fake(['api.stripe.com/*' => Http::response(['payment_status' => 'unpaid', 'status' => 'open', 'amount_total' => 5000, 'currency' => 'sar'], 200)]);

        $body = json_encode(['id' => 'evt_1', 'type' => 'checkout.session.completed', 'data' => ['object' => ['id' => 'cs_1', 'payment_status' => 'paid']]]);
        $t    = time();

        $this->webhook('stripe', $body, ['Stripe-Signature' => "t={$t},v1=".hash_hmac('sha256', "{$t}.{$body}", 'whsec_test')])->assertOk();

        $this->assertSame(PaymentStatus::Pending, $payment->refresh()->status);
        Http::assertSentCount(1);
    }

    public function test_a_real_gateway_webhook_settles_after_the_confirming_fetch(): void
    {
        Event::fake([PaymentPaid::class]);
        $payment = $this->makePayment('stripe', 'cs_1', 5000);
        Http::fake(['api.stripe.com/*' => Http::response(['payment_status' => 'paid', 'status' => 'complete', 'amount_total' => 5000, 'currency' => 'sar'], 200)]);

        $body = json_encode(['id' => 'evt_1', 'type' => 'checkout.session.completed', 'data' => ['object' => ['id' => 'cs_1', 'payment_status' => 'paid']]]);
        $t    = time();

        $this->webhook('stripe', $body, ['Stripe-Signature' => "t={$t},v1=".hash_hmac('sha256', "{$t}.{$body}", 'whsec_test')])->assertOk();

        $this->assertSame(PaymentStatus::Paid, $payment->refresh()->status);
        Event::assertDispatchedTimes(PaymentPaid::class, 1);
    }

    public function test_an_amount_that_differs_from_ours_is_not_marked_paid(): void
    {
        Event::fake([PaymentPaid::class]);
        $payment = $this->makePayment('stripe', 'cs_1', 5000);
        Http::fake(['api.stripe.com/*' => Http::response(['payment_status' => 'paid', 'status' => 'complete', 'amount_total' => 100, 'currency' => 'sar'], 200)]);

        app(PaymentService::class)->refresh($payment);

        $payment->refresh();
        $this->assertSame(PaymentStatus::Pending, $payment->status);
        $this->assertSame(100, $payment->meta['amount_mismatch']['minor']);
        Event::assertNotDispatched(PaymentPaid::class);
    }

    public function test_unknown_gateway_reference_is_logged_and_ignored(): void
    {
        [$body, $headers] = $this->stubHook('e9', 'stub_unknown', 'paid');

        $this->webhook('stub', $body, $headers)->assertOk()->assertJsonPath('data.result', 'ignored');
        $this->assertSame(1, PaymentEvent::query()->whereNull('payment_id')->count());
    }

    public function test_transitions_only_move_forward_and_fire_once(): void
    {
        $paid = $failed = 0;
        Event::listen(PaymentPaid::class, function () use (&$paid) {
            $paid++;
        });
        Event::listen(PaymentFailed::class, function () use (&$failed) {
            $failed++;
        });

        $service = app(PaymentService::class);
        $payment = $this->makePayment();

        $service->apply($payment, new PaymentResult(PaymentStatus::Pending));
        $service->apply($payment, new PaymentResult(PaymentStatus::Paid));
        $service->apply($payment, new PaymentResult(PaymentStatus::Paid));   // repeat
        $service->apply($payment, new PaymentResult(PaymentStatus::Failed)); // late failure cannot rewind
        $this->assertSame(PaymentStatus::Paid, $payment->refresh()->status);

        $service->apply($payment, new PaymentResult(PaymentStatus::Refunded)); // recorded as one refund made at the gateway
        $this->assertSame(PaymentStatus::Refunded, $payment->refresh()->status);
        $service->apply($payment, new PaymentResult(PaymentStatus::Paid));
        $this->assertSame(PaymentStatus::Refunded, $payment->refresh()->status);

        $failedPayment = $this->makePayment('stub', 'gw_2');
        $service->apply($failedPayment, new PaymentResult(PaymentStatus::Failed));
        $service->apply($failedPayment, new PaymentResult(PaymentStatus::Paid)); // failed is final

        $this->assertSame([1, 1], [$paid, $failed]);
        $this->assertSame(PaymentStatus::Failed, $failedPayment->refresh()->status);
    }

    public function test_events_fire_after_commit_and_never_on_rollback(): void
    {
        $fired = 0;
        Event::listen(PaymentPaid::class, function () use (&$fired) {
            $fired++;
        });
        $payment = $this->makePayment();

        try {
            DB::transaction(function () use ($payment, &$fired) {
                app(PaymentService::class)->apply($payment, new PaymentResult(PaymentStatus::Paid));
                $this->assertSame(0, $fired); // the listener has not run inside the open transaction
                throw new \RuntimeException('rollback');
            });
        } catch (\RuntimeException) {
            // expected
        }

        $this->assertSame(0, $fired);
        $this->assertSame(PaymentStatus::Pending, $payment->refresh()->status);

        app(PaymentService::class)->apply($payment, new PaymentResult(PaymentStatus::Paid));
        $this->assertSame(1, $fired);
    }

    public function test_payment_events_are_append_only(): void
    {
        $this->makePayment('stub', 'stub_x');
        [$body, $headers] = $this->stubHook('e1', 'stub_x', 'paid');
        $this->webhook('stub', $body, $headers);

        $event = PaymentEvent::query()->firstOrFail();

        $this->expectException(\LogicException::class);
        $event->delete();
    }

    public function test_the_same_reference_for_a_different_amount_conflicts(): void
    {
        $service = app(PaymentService::class);
        $service->create(Money::ofMinor(5000, 'SAR'), 'order-1', $this->user);

        $this->assertSame(1, Payment::query()->count());
        $this->expectException(ReferenceConflict::class);
        $service->create(Money::ofMinor(6000, 'SAR'), 'order-1', $this->user);
    }

    /** sqlite never checks a column's length, so the guard is the only thing a test can see; MySQL would give a 500. */
    public function test_a_reference_of_191_characters_is_stored_and_a_longer_one_is_refused_before_any_database_call(): void
    {
        $service = app(PaymentService::class);

        $payment = $service->create(Money::ofMinor(5000, 'SAR'), str_repeat('r', 191), $this->user);
        $this->assertSame(191, strlen($payment->fresh()->reference));

        try {
            $service->create(Money::ofMinor(5000, 'SAR'), str_repeat('r', 192), $this->user);
            $this->fail('A 192-character reference must be refused.');
        } catch (ReferenceTooLong $e) {
            $this->assertSame(422, $e->httpStatus);
        }

        $this->assertSame(1, Payment::query()->count());

        $this->expectException(ReferenceTooLong::class);
        $service->refund($payment, str_repeat('x', 192));
    }

    public function test_reconcile_settles_old_pending_payments_only(): void
    {
        Http::fake(['api.stripe.com/*' => Http::response(['payment_status' => 'paid', 'status' => 'complete', 'amount_total' => 5000, 'currency' => 'sar'], 200)]);

        $old    = $this->makePayment('stripe', 'cs_old', 5000);
        $recent = $this->makePayment('stripe', 'cs_new', 5000);
        $old->forceFill(['created_at' => now()->subHour()])->save();

        $this->artisan('payments:reconcile', ['--minutes' => 15])->assertExitCode(0);

        $this->assertSame(PaymentStatus::Paid, $old->refresh()->status);
        $this->assertSame(PaymentStatus::Pending, $recent->refresh()->status);
        Http::assertSentCount(1);
    }

    public function test_reconcile_reports_gateway_errors_with_a_failing_exit_code(): void
    {
        Http::fake(['api.stripe.com/*' => Http::response(['error' => 'down'], 500)]);
        $old = $this->makePayment('stripe', 'cs_old', 5000);
        $old->forceFill(['created_at' => now()->subHour()])->save();

        $this->artisan('payments:reconcile')->assertExitCode(1);
        $this->assertSame(PaymentStatus::Pending, $old->refresh()->status);
    }
}

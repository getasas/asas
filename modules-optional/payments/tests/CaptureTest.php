<?php

declare(strict_types=1);

namespace Modules\Payments\Tests;

use App\Support\Money;
use App\Support\ProductionChecks;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Events\PaymentPaid;
use Modules\Payments\Exceptions\CaptureNotAllowed;
use Modules\Payments\Exceptions\GatewayError;
use Modules\Payments\Exceptions\PaymentsMisconfigured;
use Modules\Payments\Models\Payment;
use Modules\Payments\Services\GatewayManager;
use Modules\Payments\Services\PaymentService;

require_once __DIR__.'/PaymentsTestCase.php';

/** payments.capture = manual: authorize, then capture or void. Stub and Moyasar (Http::fake). */
final class CaptureTest extends PaymentsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['payments.capture' => 'manual', 'payments.drivers.moyasar.publishable_key' => 'pk_test_moyasar']);
    }

    private function service(): PaymentService
    {
        return app(PaymentService::class);
    }

    /** @param array<string, mixed> $meta */
    private function authorized(array $meta = []): Payment
    {
        $payment = $this->makePayment('stub', 'gw_'.uniqid(), 5000, 'SAR', 'authorized');
        $payment->forceFill(['meta' => $meta ?: null])->save();

        return $payment;
    }

    private function stubHook(string $eventId, string $gatewayRef, string $status): void
    {
        $body = json_encode(['id' => $eventId, 'payment' => $gatewayRef, 'status' => $status]);
        $this->webhook('stub', $body, ['x-stub-signature' => hash_hmac('sha256', $body, (string) config('app.key'))])->assertOk();
    }

    public function test_an_authorized_payment_is_not_paid_until_captured_and_captures_once(): void
    {
        Event::fake([PaymentPaid::class]);

        $payment = $this->service()->create(Money::ofMinor(5000, 'SAR'), 'cap-1', $this->user);
        $this->assertTrue($payment->meta['client']['manual']);

        $this->stubHook('ev_auth', $payment->gateway_reference, 'authorized');
        $this->assertSame(PaymentStatus::Authorized, $payment->refresh()->status);
        Event::assertNotDispatched(PaymentPaid::class);

        $this->assertSame(PaymentStatus::Paid, $this->service()->capture($payment)->status);
        $this->assertSame(PaymentStatus::Paid, $this->service()->capture($payment)->status); // again: unchanged

        $this->assertSame(1, (int) Cache::get('payments.stub.capture_calls.'.$payment->getKey()));
        $this->assertNotNull($payment->refresh()->paid_at);
        Event::assertDispatchedTimes(PaymentPaid::class, 1);
    }

    public function test_void_releases_it_and_a_voided_or_pending_payment_cannot_be_captured(): void
    {
        $payment = $this->authorized();

        $this->assertSame(PaymentStatus::Voided, $this->service()->void($payment)->status);
        $this->assertSame(PaymentStatus::Voided, $this->service()->void($payment)->status);

        foreach ([$payment, $this->makePayment('stub', 'gw_pending')] as $notAuthorized) {
            try {
                $this->service()->capture($notAuthorized);
                $this->fail('Capture must be refused.');
            } catch (CaptureNotAllowed) {
            }
        }
    }

    public function test_a_capture_without_an_answer_is_settled_from_the_gateway_status(): void
    {
        $taken = $this->authorized(['stub_capture' => 'timeout', 'stub_status' => 'paid']);
        $this->assertSame(PaymentStatus::Paid, $this->service()->capture($taken)->status);

        $notTaken = $this->authorized(['stub_capture' => 'timeout', 'stub_status' => 'authorized']);

        try {
            $this->service()->capture($notTaken);
            $this->fail('An unconfirmed capture must raise.');
        } catch (GatewayError) {
            $this->assertSame(PaymentStatus::Authorized, $notTaken->refresh()->status);
        }
    }

    public function test_manual_capture_is_refused_for_a_driver_that_cannot_capture(): void
    {
        $this->assertSame([], GatewayManager::configErrors('moyasar'));
        $this->assertStringContainsString('PAYMENTS_CAPTURE=manual', GatewayManager::configErrors('tap')[0]);

        config(['payments.capture' => 'later']);
        $this->assertStringContainsString('auto or manual', GatewayManager::configErrors('stub')[0]);

        config(['payments.capture' => 'manual']);
        Http::fake();

        try {
            $this->service()->create(Money::ofMinor(5000, 'SAR'), 'cap-tap', $this->user, null, ['driver' => 'tap']);
            $this->fail('Manual capture on tap must be refused.');
        } catch (PaymentsMisconfigured) {
        }

        Http::assertNothingSent();
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_moyasar_manual_capture_uses_the_form_then_the_payments_api(): void
    {
        config(['payments.methods' => 'card,mada,applepay,stcpay']);
        Http::fake([
            'api.moyasar.com/v1/payments/*/capture' => Http::response(['id' => 'x', 'status' => 'captured', 'amount' => 5000, 'currency' => 'SAR']),
            'api.moyasar.com/v1/payments/*'         => Http::response(['id' => 'x', 'status' => 'authorized', 'amount' => 5000, 'currency' => 'SAR']),
        ]);

        $payment = $this->service()->create(Money::ofMinor(5000, 'SAR'), 'cap-moy', $this->user, null, ['driver' => 'moyasar']);
        Http::assertNothingSent(); // the client's Moyasar form creates the payment

        $client = $payment->meta['client'];
        $this->assertSame($payment->gateway_reference, $client['given_id']);
        $this->assertSame(['creditcard', 'applepay'], $client['methods']); // stcpay cannot authorize only
        $this->assertSame(['manual' => true], $client['credit_card']);
        $this->assertSame('pk_test_moyasar', $client['publishable_api_key']);

        // The webhook carries the payment object: its id is our given_id.
        $body = json_encode(['id' => 'evt_m1', 'type' => 'payment_authorized', 'secret_token' => 'moyasar-hook-secret', 'data' => ['id' => $payment->gateway_reference, 'status' => 'authorized']]);
        $this->webhook('moyasar', $body)->assertOk()->assertJsonPath('data.result', 'processed');
        $this->assertSame(PaymentStatus::Authorized, $payment->refresh()->status);

        $this->assertSame(PaymentStatus::Paid, $this->service()->capture($payment)->status);
        Http::assertSent(fn ($r) => $r->method() === 'POST' && $r->url() === 'https://api.moyasar.com/v1/payments/'.$payment->gateway_reference.'/capture');
    }

    public function test_reconcile_settles_authorizations_voided_at_the_gateway(): void
    {
        $payment = $this->authorized(['stub_status' => 'voided']);
        $payment->forceFill(['created_at' => now()->subHour()])->save();

        $this->artisan('payments:reconcile')->assertSuccessful();

        $this->assertSame(PaymentStatus::Voided, $payment->refresh()->status);
    }

    public function test_manual_capture_with_mada_warns_before_going_live(): void
    {
        config(['payments.methods' => 'card,mada']);

        $this->assertNotEmpty(array_filter(ProductionChecks::warnings(), fn (string $w) => str_contains($w, 'mada')));
    }
}

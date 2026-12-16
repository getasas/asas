<?php

declare(strict_types=1);

namespace Modules\Payments\Tests;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Events\PaymentAuthorized;
use Modules\Payments\Events\PaymentPaid;
use Modules\Payments\Services\PaymentService;

require_once __DIR__.'/PaymentsTestCase.php';

/** `PaymentAuthorized`: fired once on the first move to authorized, after commit; never for a refused amount. */
final class PaymentAuthorizedEventTest extends PaymentsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['payments.capture' => 'manual', 'payments.drivers.moyasar.publishable_key' => 'pk_test_moyasar']);
    }

    /** @return array{0: string, 1: array<string, string>} */
    private function stubHook(string $eventId, string $gatewayRef, string $status): array
    {
        $body = json_encode(['id' => $eventId, 'payment' => $gatewayRef, 'status' => $status]);

        return [$body, ['x-stub-signature' => hash_hmac('sha256', $body, (string) config('app.key'))]];
    }

    public function test_a_webhook_authorization_fires_it_once_and_a_repeat_does_not(): void
    {
        Event::fake([PaymentAuthorized::class, PaymentPaid::class]);
        $payment = $this->makePayment('stub', 'stub_x');

        [$body, $headers] = $this->stubHook('e1', 'stub_x', 'authorized');
        $this->webhook('stub', $body, $headers)->assertOk()->assertJsonPath('data.result', 'processed');
        $this->webhook('stub', $body, $headers)->assertOk()->assertJsonPath('data.result', 'duplicate');

        [$again, $againHeaders] = $this->stubHook('e2', 'stub_x', 'authorized'); // a new delivery of the same fact
        $this->webhook('stub', $again, $againHeaders)->assertOk();

        $this->assertSame(PaymentStatus::Authorized, $payment->refresh()->status);
        Event::assertDispatchedTimes(PaymentAuthorized::class, 1);
        Event::assertNotDispatched(PaymentPaid::class); // paid fires only on capture
    }

    public function test_a_refresh_authorization_fires_it_once(): void
    {
        Event::fake([PaymentAuthorized::class]);
        $payment = $this->makePayment('stub', 'stub_x');
        $payment->forceFill(['meta' => ['stub_status' => 'authorized']])->save();

        $service = app(PaymentService::class);
        $service->refresh($payment);
        $service->refresh($payment->refresh());

        $this->assertSame(PaymentStatus::Authorized, $payment->refresh()->status);
        Event::assertDispatchedTimes(PaymentAuthorized::class, 1);
    }

    public function test_an_amount_that_differs_from_ours_does_not_fire_it(): void
    {
        Event::fake([PaymentAuthorized::class]);
        Http::fake(['api.moyasar.com/v1/payments/*' => Http::response(['id' => 'x', 'status' => 'authorized', 'amount' => 100, 'currency' => 'SAR'])]);
        $payment = $this->makePayment('moyasar', 'mo_1', 5000);
        $payment->forceFill(['meta' => ['moyasar_flow' => 'payment']])->save();

        app(PaymentService::class)->refresh($payment);

        $payment->refresh();
        $this->assertSame(PaymentStatus::Pending, $payment->status);
        $this->assertSame(100, $payment->meta['amount_mismatch']['minor']);
        Event::assertNotDispatched(PaymentAuthorized::class);
    }

    public function test_it_fires_after_commit_and_never_on_rollback(): void
    {
        $this->assertContains(ShouldDispatchAfterCommit::class, class_implements(PaymentAuthorized::class));

        $fired = 0;
        Event::listen(PaymentAuthorized::class, function () use (&$fired) {
            $fired++;
        });
        $payment = $this->makePayment('stub', 'stub_x');
        $payment->forceFill(['meta' => ['stub_status' => 'authorized']])->save();

        try {
            DB::transaction(function () use ($payment, &$fired): void {
                app(PaymentService::class)->refresh($payment);
                $this->assertSame(0, $fired); // the transaction has not committed yet
                throw new \RuntimeException('roll back');
            });
        } catch (\RuntimeException) {
            // expected
        }

        $this->assertSame(0, $fired);
    }
}

<?php

declare(strict_types=1);

namespace Modules\Payments\Tests;

use App\Support\Money;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Events\ChargeNeedsReview;
use Modules\Payments\Events\PaymentCreateInDoubt;
use Modules\Payments\Events\PaymentFailed;
use Modules\Payments\Events\PaymentPaid;
use Modules\Payments\Exceptions\GatewayError;
use Modules\Payments\Models\Payment;
use Modules\Payments\Services\PaymentService;

require_once __DIR__.'/PaymentsTestCase.php';

/**
 * A create call that gets no answer (timeout, 5xx) may still have made the charge at the gateway. The payment is kept
 * (pending, in doubt), never started twice, and settled only from the gateway's own API: a webhook (the charge read by
 * its signed id), payments:reconcile or the same reference again (looked up by reference). Tap is checked with
 * Http::fake (from its public docs; no sandbox), the flow itself with the stub.
 */
final class PaymentInDoubtTest extends PaymentsTestCase
{
    private function service(): PaymentService
    {
        return app(PaymentService::class);
    }

    private static function sar(int $minor): Money
    {
        return Money::ofMinor($minor, 'SAR');
    }

    /** A Tap charge object as GET /charges/{id} answers it. */
    private static function tapCharge(string $id, string $reference, string $status = 'CAPTURED', string $amount = '50.00', string $currency = 'SAR'): array
    {
        return ['id' => $id, 'status' => $status, 'amount' => $amount, 'currency' => $currency, 'reference' => ['transaction' => $reference, 'order' => $reference], 'transaction' => ['url' => 'https://checkout.tap.test/'.$id]];
    }

    /** A signed Tap webhook for a charge; the body's own reference is what an attacker would control (it is not signed). */
    private function tapHook(string $id, string $status = 'CAPTURED', string $bodyReference = 'whatever'): array
    {
        $data = ['id' => $id, 'amount' => '50.00', 'currency' => 'SAR', 'status' => $status, 'gateway' => ['reference' => 'gwr'], 'reference' => ['payment' => 'pr', 'transaction' => $bodyReference], 'transaction' => ['created' => '1700000000000']];
        $sig  = hash_hmac('sha256', 'x_id'.$id.'x_amount50.00x_currencySARx_gateway_referencegwrx_payment_referenceprx_status'.$status.'x_created1700000000000', 'sk_test_tap');

        return [json_encode($data), ['hashstring' => $sig]];
    }

    private function tapCreateTimesOut(array $routes = []): void
    {
        Http::fake($routes + ['api.tap.company/v2/charges' => fn () => throw new ConnectionException('cURL error 28: Operation timed out')]);
    }

    // ---- the bug: a timeout deleted a payment the gateway may have charged ----

    public function test_a_tap_timeout_on_create_keeps_the_payment_in_doubt(): void
    {
        Event::fake([PaymentCreateInDoubt::class]);
        $this->tapCreateTimesOut();

        $payment = $this->service()->create(self::sar(5000), 'order-doubt-1', $this->user, null, ['driver' => 'tap']);

        $this->assertTrue($payment->exists);
        $this->assertSame(PaymentStatus::Pending, $payment->status);
        $this->assertNull($payment->gateway_reference);
        $this->assertTrue($payment->refresh()->isInDoubt());
        $this->assertSame(1, Payment::query()->count());
        Event::assertDispatchedTimes(PaymentCreateInDoubt::class, 1);
    }

    public function test_a_tap_5xx_on_create_keeps_the_payment_too(): void
    {
        Http::fake(['api.tap.company/v2/charges' => Http::response(['errors' => [['code' => '5000']]], 502)]);

        $this->assertTrue($this->service()->create(self::sar(5000), 'order-doubt-5xx', $this->user, null, ['driver' => 'tap'])->isInDoubt());
    }

    public function test_a_clear_refusal_still_removes_the_row_so_the_reference_can_be_used_again(): void
    {
        Http::fake(['api.tap.company/v2/charges' => Http::sequence()->push(['errors' => [['code' => '1108', 'description' => 'invalid']]], 400)->push(['id' => 'chg_ok', 'status' => 'INITIATED', 'transaction' => ['url' => 'https://checkout.tap.test/chg_ok']], 200)]);

        try {
            $this->service()->create(self::sar(5000), 'order-refused', $this->user, null, ['driver' => 'tap']);
            $this->fail('GatewayError expected');
        } catch (GatewayError $e) {
            $this->assertFalse($e->inDoubt());
            $this->assertSame(0, Payment::query()->count());
        }

        $this->assertSame('chg_ok', $this->service()->create(self::sar(5000), 'order-refused', $this->user, null, ['driver' => 'tap'])->gateway_reference);
    }

    public function test_a_webhook_after_the_timeout_settles_the_payment_through_the_fetched_charge(): void
    {
        Event::fake([PaymentPaid::class]);
        $this->tapCreateTimesOut(['api.tap.company/v2/charges/chg_late' => Http::response(self::tapCharge('chg_late', 'order-doubt-2'))]);
        $payment = $this->service()->create(self::sar(5000), 'order-doubt-2', $this->user, null, ['driver' => 'tap']);

        [$body, $headers] = $this->tapHook('chg_late');
        $this->webhook('tap', $body, $headers)->assertOk()->assertJsonPath('data.result', 'processed');

        $payment->refresh();
        $this->assertSame('chg_late', $payment->gateway_reference);
        $this->assertSame(PaymentStatus::Paid, $payment->status);
        $this->assertFalse($payment->isInDoubt());
        Event::assertDispatchedTimes(PaymentPaid::class, 1);
        // the link came from the authenticated API, not from the webhook body
        Http::assertSent(fn (Request $r) => $r->method() === 'GET' && $r->url() === 'https://api.tap.company/v2/charges/chg_late');
    }

    public function test_a_webhook_whose_reference_is_forged_does_not_attach_a_strangers_charge(): void
    {
        // The body claims our reference; the API says the charge belongs to another order.
        $this->tapCreateTimesOut(['api.tap.company/v2/charges/chg_other' => Http::response(self::tapCharge('chg_other', 'someone-else'))]);
        $payment = $this->service()->create(self::sar(5000), 'order-doubt-3', $this->user, null, ['driver' => 'tap']);

        [$body, $headers] = $this->tapHook('chg_other', 'CAPTURED', 'order-doubt-3');
        $this->webhook('tap', $body, $headers)->assertOk()->assertJsonPath('data.result', 'ignored');

        $this->assertTrue($payment->refresh()->isInDoubt());
        $this->assertSame(PaymentStatus::Pending, $payment->status);
    }

    public function test_a_charge_with_another_amount_is_flagged_not_attached(): void
    {
        Event::fake([ChargeNeedsReview::class, PaymentPaid::class]);
        $this->tapCreateTimesOut(['api.tap.company/v2/charges/chg_odd' => Http::response(self::tapCharge('chg_odd', 'order-doubt-4', 'CAPTURED', '5.00'))]);
        $payment = $this->service()->create(self::sar(5000), 'order-doubt-4', $this->user, null, ['driver' => 'tap']);

        [$body, $headers] = $this->tapHook('chg_odd');
        $this->webhook('tap', $body, $headers)->assertOk()->assertJsonPath('data.result', 'ignored');

        $payment->refresh();
        $this->assertTrue($payment->isInDoubt());
        $this->assertSame(['chg_odd' => 'mismatch'], $payment->meta['charges_to_review']);
        Event::assertDispatched(ChargeNeedsReview::class, fn (ChargeNeedsReview $e) => $e->reason === 'mismatch' && $e->gatewayReference === 'chg_odd');
        Event::assertNotDispatched(PaymentPaid::class);
    }

    public function test_an_ordinary_unknown_webhook_makes_no_lookup(): void
    {
        Http::fake();
        [$body, $headers] = $this->tapHook('chg_not_ours');

        $this->webhook('tap', $body, $headers)->assertOk()->assertJsonPath('data.result', 'ignored');
        Http::assertNothingSent(); // no payment of this driver is in doubt
    }

    public function test_reconcile_finds_the_tap_charge_by_reference(): void
    {
        $this->tapCreateTimesOut(['api.tap.company/v2/charges/list' => Http::response(['object_type' => 'list', 'has_more' => false, 'charges' => [self::tapCharge('chg_found', 'order-doubt-5')]])]);
        $payment = $this->service()->create(self::sar(5000), 'order-doubt-5', $this->user, null, ['driver' => 'tap']);
        $this->travel(20)->minutes();

        Artisan::call('payments:reconcile');

        $payment->refresh();
        $this->assertSame('chg_found', $payment->gateway_reference);
        $this->assertSame(PaymentStatus::Paid, $payment->status);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.tap.company/v2/charges/list'
            && $r['reference']                        === ['transaction' => ['order-doubt-5']]
            && $r['limit']                            === 50
            && isset($r['period']['date']['from'], $r['period']['date']['to']));
    }

    // ---- the flow, with the stub ----

    private function stubInDoubt(string $mode, string $reference = 'order-stub'): Payment
    {
        $payment = $this->service()->create(self::sar(5000), $reference, $this->user, null, ['meta' => ['stub_create' => $mode]]);
        $this->assertTrue($payment->isInDoubt());

        return $payment;
    }

    public function test_the_same_reference_again_looks_up_and_never_creates_twice(): void
    {
        $payment = $this->stubInDoubt('timeout_created');

        $again = $this->service()->create(self::sar(5000), 'order-stub', $this->user);

        $this->assertSame($payment->getKey(), $again->getKey());
        $this->assertFalse($again->isInDoubt());
        $this->assertNotNull($again->gateway_reference);
        $this->assertNotNull($again->redirect_url); // the customer can still pay the charge that was made
        $this->assertSame(1, (int) Cache::get('payments.stub.create_calls.order-stub'));
    }

    public function test_nothing_found_stays_in_doubt_until_the_charge_could_no_longer_be_paid(): void
    {
        Event::fake([PaymentFailed::class]);
        $payment = $this->stubInDoubt('timeout');

        $this->assertTrue($this->service()->create(self::sar(5000), 'order-stub', $this->user)->isInDoubt()); // too early to say
        $this->travel(30)->minutes();
        Artisan::call('payments:reconcile');
        $this->assertTrue($payment->refresh()->isInDoubt());

        $this->travel(61)->minutes(); // past payments.in_doubt_fail_after_minutes (90)
        Artisan::call('payments:reconcile');

        $payment->refresh();
        $this->assertSame(PaymentStatus::Failed, $payment->status);
        $this->assertSame('not_found', $payment->meta['in_doubt_result']);
        $this->assertSame(1, (int) Cache::get('payments.stub.create_calls.order-stub'));
        Event::assertDispatchedTimes(PaymentFailed::class, 1);
    }

    public function test_a_stub_webhook_after_the_timeout_settles_it(): void
    {
        $payment  = $this->stubInDoubt('timeout_created', 'order-stub-hook');
        $chargeId = Cache::get('payments.stub.charges.order-stub-hook')[0];
        $body     = json_encode(['id' => 'evt_late', 'payment' => $chargeId, 'status' => 'paid']);

        $this->webhook('stub', $body, ['x-stub-signature' => hash_hmac('sha256', $body, (string) config('app.key'))])->assertOk()->assertJsonPath('data.result', 'processed');

        $payment->refresh();
        $this->assertSame($chargeId, $payment->gateway_reference);
        $this->assertSame(PaymentStatus::Paid, $payment->status);
    }

    public function test_two_charges_under_one_reference_attach_the_paid_one_and_flag_the_other(): void
    {
        Event::fake([ChargeNeedsReview::class]);
        $payment = $this->stubInDoubt('timeout_created', 'order-two');
        Cache::forever('payments.stub.charges.order-two', [...Cache::get('payments.stub.charges.order-two'), 'stub_second']);
        $payment->forceFill(['meta' => $payment->meta + ['stub_status' => 'paid']])->save();
        $this->travel(20)->minutes();

        Artisan::call('payments:reconcile');

        $payment->refresh();
        $this->assertSame(PaymentStatus::Paid, $payment->status);
        $this->assertCount(1, $payment->meta['charges_to_review']);
        $this->assertSame('extra_charge', array_values($payment->meta['charges_to_review'])[0]);
        $this->assertArrayNotHasKey($payment->gateway_reference, $payment->meta['charges_to_review']);
        Event::assertDispatchedTimes(ChargeNeedsReview::class, 1);
    }

    public function test_a_driver_that_cannot_look_up_leaves_it_for_a_person(): void
    {
        Http::fake(['api.moyasar.com/*' => Http::response(['message' => 'down'], 503)]);
        $payment = $this->service()->create(self::sar(5000), 'order-moyasar', $this->user, null, ['driver' => 'moyasar']);
        $this->assertTrue($payment->isInDoubt());
        $this->travel(200)->minutes();

        $this->assertSame(0, Artisan::call('payments:reconcile'));
        $this->assertStringContainsString('1 in doubt for a person', Artisan::output());
        $this->assertTrue($payment->refresh()->isInDoubt()); // never failed blindly: only a person can say
    }

    // ---- the client endpoint ----

    public function test_the_endpoint_answers_503_in_doubt_and_the_same_key_later_gets_the_payment(): void
    {
        config(['payments.driver' => 'tap']);
        Http::fake([
            'api.tap.company/v2/charges/list' => Http::sequence()
                ->push(['charges' => []])
                ->push(['charges' => [self::tapCharge('chg_ep', 'u'.$this->user->getKey().':pay-doubt-0001', 'INITIATED')]]),
            'api.tap.company/v2/charges' => Http::response(['errors' => []], 504), // a gateway timeout: no answer
        ]);

        $post = fn () => $this->actingAsUser($this->user)->postJson('/api/v1/client/payments', ['amount' => 5000], ['Idempotency-Key' => 'pay-doubt-0001']);

        $post()->assertStatus(503)->assertJsonPath('data.error_code', 'PAYMENT_IN_DOUBT')->assertHeader('Retry-After', '60');
        $post()->assertStatus(503); // still nothing listed: not a stored answer, the lookup ran again
        $post()->assertCreated()->assertJsonPath('data.redirect_url', 'https://checkout.tap.test/chg_ep');

        $this->assertSame(1, Payment::query()->count());
        Http::assertSentCount(3); // one create, two lookups: the charge was never made twice
    }
}

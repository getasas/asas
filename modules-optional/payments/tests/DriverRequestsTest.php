<?php

declare(strict_types=1);

namespace Modules\Payments\Tests;

use App\Support\Money;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Modules\Payments\Enums\Feature;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Enums\RefundStatus;
use Modules\Payments\Exceptions\DriverUnavailable;
use Modules\Payments\Exceptions\GatewayError;
use Modules\Payments\Exceptions\NotSupported;
use Modules\Payments\Models\Payment;
use Modules\Payments\Services\PaymentService;

require_once __DIR__.'/PaymentsTestCase.php';

/** Request shape per driver and gateway status mapping. Http::fake only: nothing here touches a real gateway. */
final class DriverRequestsTest extends PaymentsTestCase
{
    private function start(string $driver, int $minor = 12550, string $currency = 'SAR'): Payment
    {
        return app(PaymentService::class)->create(Money::ofMinor($minor, $currency), 'ref-'.$driver, $this->user, null, ['driver' => $driver, 'description' => 'Top up']);
    }

    public function test_moyasar_creates_an_invoice_in_minor_units_with_basic_auth(): void
    {
        Http::fake(['api.moyasar.com/*' => Http::response(['id' => 'inv_1', 'url' => 'https://checkout.moyasar.test/inv_1', 'status' => 'initiated'], 201)]);

        $payment = $this->start('moyasar');

        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.moyasar.com/v1/invoices'
            && $r->method()                           === 'POST'
            && $r['amount']                           === 12550 && $r['currency'] === 'SAR'
            && $r['callback_url']                     === url('/api/v1/webhooks/payments/moyasar')
            && $r['success_url']                      === 'https://app.example.test/return'
            && $r->header('Authorization')[0]         === 'Basic '.base64_encode('sk_test_moyasar:'));

        $this->assertSame('inv_1', $payment->gateway_reference);
        $this->assertSame('https://checkout.moyasar.test/inv_1', $payment->redirect_url);
        $this->assertSame(PaymentStatus::Pending, $payment->status);
    }

    public function test_tap_creates_a_charge_in_major_units_with_bearer_token(): void
    {
        Http::fake(['api.tap.company/*' => Http::response(['id' => 'chg_1', 'status' => 'INITIATED', 'transaction' => ['url' => 'https://tap.test/pay/chg_1']], 200)]);

        $payment = $this->start('tap');

        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.tap.company/v2/charges'
            && $r['amount']                           === '125.50' && $r['currency'] === 'SAR'
            && $r['reference']['transaction']         === 'ref-tap'
            && $r['post']['url']                      === url('/api/v1/webhooks/payments/tap')
            && $r->header('Authorization')[0]         === 'Bearer sk_test_tap');

        $this->assertSame('chg_1', $payment->gateway_reference);
        $this->assertSame('https://tap.test/pay/chg_1', $payment->redirect_url);
    }

    public function test_hyperpay_creates_a_checkout_form_encoded_and_exposes_the_widget_data(): void
    {
        Http::fake(['eu-test.oppwa.com/*' => Http::response(['id' => 'CHK123', 'result' => ['code' => '000.200.100']], 200)]);

        $payment = $this->start('hyperpay');

        Http::assertSent(fn (Request $r) => $r->url() === 'https://eu-test.oppwa.com/v1/checkouts'
            && $r->isForm()
            && $r['entityId']                 === 'hp-entity' && $r['amount'] === '125.50' && $r['currency'] === 'SAR'
            && $r['paymentType']              === 'DB' && $r['merchantTransactionId'] === 'ref-hyperpay'
            && $r->header('Authorization')[0] === 'Bearer hp-token');

        $this->assertSame('CHK123', $payment->gateway_reference);
        $this->assertNull($payment->redirect_url);
        $this->assertSame('CHK123', $payment->meta['client']['checkout_id']);
        $this->assertStringContainsString('paymentWidgets.js?checkoutId=CHK123', $payment->meta['client']['widget_script']);
    }

    public function test_paytabs_creates_a_payment_request_with_the_server_key_header(): void
    {
        Http::fake(['secure.paytabs.sa/*' => Http::response(['tran_ref' => 'TST001', 'redirect_url' => 'https://secure.paytabs.sa/payment/page/ABC'], 200)]);

        $payment = $this->start('paytabs');

        Http::assertSent(fn (Request $r) => $r->url() === 'https://secure.paytabs.sa/payment/request'
            && $r['profile_id']                       === 12345 && $r['tran_type'] === 'sale' && $r['tran_class'] === 'ecom'
            && $r['cart_id']                          === 'ref-paytabs' && $r['cart_currency'] === 'SAR' && $r['cart_amount'] == 125.5
            && $r['callback']                         === url('/api/v1/webhooks/payments/paytabs')
            && $r->header('authorization')[0]         === 'paytabs-server-key');

        $this->assertSame('TST001', $payment->gateway_reference);
        $this->assertSame('https://secure.paytabs.sa/payment/page/ABC', $payment->redirect_url);
    }

    public function test_stripe_creates_a_checkout_session_form_encoded_in_minor_units(): void
    {
        Http::fake(['api.stripe.com/*' => Http::response(['id' => 'cs_test_1', 'url' => 'https://checkout.stripe.test/cs_test_1'], 200)]);

        $payment = $this->start('stripe');

        Http::assertSent(function (Request $r) {
            parse_str($r->body(), $body);

            return $r->url() === 'https://api.stripe.com/v1/checkout/sessions'
                && $r->isForm()
                && $body['mode']                                       === 'payment'
                && $body['line_items'][0]['price_data']['unit_amount'] === '12550'
                && $body['line_items'][0]['price_data']['currency']    === 'sar'
                && $body['client_reference_id']                        === 'ref-stripe'
                && $r->header('Authorization')[0]                      === 'Bearer sk_test_stripe';
        });

        $this->assertSame('cs_test_1', $payment->gateway_reference);
        $this->assertSame('https://checkout.stripe.test/cs_test_1', $payment->redirect_url);
    }

    public function test_a_gateway_refusal_leaves_no_payment_row_and_the_reference_can_be_retried(): void
    {
        // A clear refusal (4xx) made nothing. A 5xx or no answer keeps the row in doubt instead (PaymentInDoubtTest).
        Http::fake(['api.moyasar.com/*' => Http::sequence()->push(['message' => 'invalid'], 400)->push(['id' => 'inv_2', 'url' => 'https://x.test/2'], 201)]);

        try {
            $this->start('moyasar');
            $this->fail('GatewayError expected');
        } catch (GatewayError) {
            $this->assertSame(0, Payment::query()->count());
        }

        $this->assertSame('inv_2', $this->start('moyasar')->gateway_reference);
    }

    public function test_the_same_reference_calls_the_gateway_once(): void
    {
        Http::fake(['api.moyasar.com/*' => Http::response(['id' => 'inv_1', 'url' => 'https://x.test/1'], 201)]);

        $first  = $this->start('moyasar');
        $second = $this->start('moyasar');

        $this->assertSame($first->getKey(), $second->getKey());
        Http::assertSentCount(1);
    }

    public function test_a_selected_driver_without_credentials_is_unavailable(): void
    {
        config(['payments.drivers.stripe.secret_key' => '']);
        Http::fake();

        $this->expectException(DriverUnavailable::class);
        $this->start('stripe');
    }

    public function test_refund_is_refused_by_drivers_without_it(): void
    {
        $this->assertTrue($this->manager()->driver('moyasar')->supports(Feature::Refund));

        $this->expectException(NotSupported::class);
        $this->manager()->driver('paytabs', Feature::Refund);
    }

    public function test_moyasar_refund_goes_to_the_invoice_payment_in_minor_units(): void
    {
        Http::fake([
            'api.moyasar.com/v1/invoices/*'        => Http::response(['id' => 'inv_r', 'status' => 'paid', 'amount' => 5000, 'currency' => 'SAR', 'payments' => [['id' => 'pay_failed', 'status' => 'failed'], ['id' => 'pay_ok', 'status' => 'paid', 'refunded' => 0]]]),
            'api.moyasar.com/v1/payments/*/refund' => Http::response(['id' => 'pay_ok', 'status' => 'refunded', 'amount' => 5000, 'refunded' => 1500]),
        ]);

        $payment = $this->makePayment('moyasar', 'inv_r', 5000, 'SAR', 'paid');
        $refund  = app(PaymentService::class)->refund($payment, 'rf-1', Money::ofMinor(1500, 'SAR'));

        $this->assertSame(RefundStatus::Succeeded, $refund->status);
        $this->assertSame(PaymentStatus::PartiallyRefunded, $payment->refresh()->status);
        Http::assertSent(fn ($r) => $r->url() === 'https://api.moyasar.com/v1/payments/pay_ok/refund' && $r['amount'] === 1500);
    }

    public function test_status_mapping_per_driver(): void
    {
        $cases = [
            ['moyasar', 'api.moyasar.com/*', 'inv_s', 12550, 'SAR', fn (string $s) => ['status' => $s, 'amount' => 12550, 'currency' => 'SAR'],
                ['paid' => 'paid', 'captured' => 'paid', 'authorized' => 'authorized', 'voided' => 'voided', 'initiated' => 'pending', 'failed' => 'failed', 'expired' => 'failed', 'refunded' => 'refunded']],
            ['tap', 'api.tap.company/*', 'chg_s', 12550, 'SAR', fn (string $s) => ['status' => $s, 'amount' => 125.5, 'currency' => 'SAR'],
                ['CAPTURED' => 'paid', 'INITIATED' => 'pending', 'DECLINED' => 'failed', 'CANCELLED' => 'failed', 'ABANDONED' => 'failed']],
            ['hyperpay', 'eu-test.oppwa.com/*', 'CHK_S', 12550, 'SAR', fn (string $s) => ['result' => ['code' => $s], 'amount' => '125.50', 'currency' => 'SAR'],
                ['000.100.110' => 'paid', '000.000.000' => 'paid', '000.200.000' => 'pending', '700.400.580' => 'pending', '800.100.151' => 'failed']],
            ['paytabs', 'secure.paytabs.sa/*', 'TRN_S', 12550, 'SAR', fn (string $s) => ['payment_result' => ['response_status' => $s], 'cart_amount' => '125.50', 'cart_currency' => 'SAR'],
                ['A' => 'paid', 'H' => 'pending', 'P' => 'pending', 'D' => 'failed', 'E' => 'failed', 'X' => 'failed']],
        ];

        $current = [];

        foreach ($cases as [$driver, $host, $ref, $minor, $currency, $body, $map]) {
            Http::fake([$host => function () use (&$current) {
                return Http::response($current, 200);
            }]);

            foreach ($map as $gatewayStatus => $expected) {
                $current = $body((string) $gatewayStatus);

                $result = $this->manager()->driver($driver)->fetchStatus($this->makePayment($driver, $ref.$gatewayStatus, $minor, $currency));

                $this->assertSame($expected, $result->status->value, "{$driver}: {$gatewayStatus}");
                $this->assertSame($minor, $result->amount?->minor, "{$driver} amount for {$gatewayStatus}");
            }
        }
    }

    public function test_stripe_status_mapping(): void
    {
        $cases = [
            ['paid', 'complete', 'paid'],
            ['unpaid', 'open', 'pending'],
            ['unpaid', 'expired', 'failed'],
        ];

        $current = [];
        Http::fake(['api.stripe.com/*' => function () use (&$current) {
            return Http::response($current, 200);
        }]);

        foreach ($cases as $i => [$paymentStatus, $status, $expected]) {
            $current = ['payment_status' => $paymentStatus, 'status' => $status, 'amount_total' => 12550, 'currency' => 'sar'];

            $result = $this->manager()->driver('stripe')->fetchStatus($this->makePayment('stripe', 'cs_'.$i, 12550));

            $this->assertSame($expected, $result->status->value);
            $this->assertTrue($result->amount->equals(Money::ofMinor(12550, 'SAR')));
        }
    }

    public function test_hyperpay_fetch_hits_the_checkout_payment_url_with_the_entity_id(): void
    {
        Http::fake(['eu-test.oppwa.com/*' => Http::response(['result' => ['code' => '000.100.110'], 'amount' => '125.50', 'currency' => 'SAR'], 200)]);

        $this->manager()->driver('hyperpay')->fetchStatus($this->makePayment('hyperpay', 'CHK9'));

        Http::assertSent(fn (Request $r) => $r->method() === 'GET' && str_starts_with($r->url(), 'https://eu-test.oppwa.com/v1/checkouts/CHK9/payment') && str_contains($r->url(), 'entityId=hp-entity'));
    }
}

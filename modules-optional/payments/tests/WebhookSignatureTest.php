<?php

declare(strict_types=1);

namespace Modules\Payments\Tests;

use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Exceptions\InvalidWebhookSignature;

require_once __DIR__.'/PaymentsTestCase.php';

/** Good and bad signature for every driver. A bad signature must throw before anything is read from the body. */
final class WebhookSignatureTest extends PaymentsTestCase
{
    public function test_stub_signature(): void
    {
        $body = json_encode(['id' => 'e1', 'payment' => 'stub_1', 'status' => 'paid']);
        $sig  = hash_hmac('sha256', $body, (string) config('app.key'));

        $event = $this->manager()->driver('stub')->parseWebhook($body, ['x-stub-signature' => $sig]);
        $this->assertSame('e1', $event->eventId);
        $this->assertSame(PaymentStatus::Paid, $event->status);

        $this->expectException(InvalidWebhookSignature::class);
        $this->manager()->driver('stub')->parseWebhook($body, ['x-stub-signature' => 'nope']);
    }

    public function test_moyasar_secret_token(): void
    {
        $body = json_encode(['id' => 'evt_1', 'type' => 'payment_paid', 'secret_token' => 'moyasar-hook-secret', 'data' => ['id' => 'pay_1', 'invoice_id' => 'inv_1', 'status' => 'paid']]);

        $event = $this->manager()->driver('moyasar')->parseWebhook($body, []);
        $this->assertSame('evt_1', $event->eventId);
        $this->assertSame('inv_1', $event->gatewayReference);
        $this->assertSame(PaymentStatus::Paid, $event->status);

        $this->expectException(InvalidWebhookSignature::class);
        $this->manager()->driver('moyasar')->parseWebhook(str_replace('moyasar-hook-secret', 'wrong', $body), []);
    }

    private function tapBody(string $status = 'CAPTURED'): string
    {
        return json_encode(['id' => 'chg_1', 'amount' => 125.5, 'currency' => 'SAR', 'status' => $status, 'created' => '1700000000000', 'gateway' => ['reference' => 'gwr'], 'reference' => ['payment' => 'pr']]);
    }

    public function test_tap_hashstring(): void
    {
        $string = 'x_idchg_1x_amount125.50x_currencySARx_gateway_referencegwrx_payment_referenceprx_statusCAPTUREDx_created1700000000000';
        $sig    = hash_hmac('sha256', $string, 'sk_test_tap');

        $event = $this->manager()->driver('tap')->parseWebhook($this->tapBody(), ['hashstring' => $sig]);
        $this->assertSame('chg_1', $event->gatewayReference);
        $this->assertSame(PaymentStatus::Paid, $event->status);

        $this->expectException(InvalidWebhookSignature::class);
        $this->manager()->driver('tap')->parseWebhook($this->tapBody('FAILED'), ['hashstring' => $sig]); // tampered status
    }

    private function hyperpayEncrypt(string $plain): array
    {
        $iv     = random_bytes(12);
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', str_repeat('k', 32), OPENSSL_RAW_DATA, $iv, $tag);

        return [bin2hex($cipher), ['x-initialization-vector' => bin2hex($iv), 'x-authentication-tag' => bin2hex($tag)]];
    }

    public function test_hyperpay_encrypted_body(): void
    {
        [$body, $headers] = $this->hyperpayEncrypt(json_encode(['type' => 'PAYMENT', 'payload' => ['id' => 'pay_9', 'ndc' => 'CHK1', 'result' => ['code' => '000.100.110']]]));

        $event = $this->manager()->driver('hyperpay')->parseWebhook($body, $headers);
        $this->assertSame('pay_9', $event->eventId);
        $this->assertSame('CHK1', $event->gatewayReference);
        $this->assertSame(PaymentStatus::Paid, $event->status);

        $headers['x-authentication-tag'] = bin2hex(random_bytes(16));
        $this->expectException(InvalidWebhookSignature::class);
        $this->manager()->driver('hyperpay')->parseWebhook($body, $headers);
    }

    public function test_hyperpay_rejects_garbage_without_headers(): void
    {
        $this->expectException(InvalidWebhookSignature::class);
        $this->manager()->driver('hyperpay')->parseWebhook('not hex at all', []);
    }

    public function test_paytabs_signature_header(): void
    {
        $body = json_encode(['tran_ref' => 'TST1', 'cart_id' => 'ref-1', 'cart_amount' => '125.50', 'payment_result' => ['response_status' => 'A']]);
        $sig  = hash_hmac('sha256', $body, 'paytabs-server-key');

        $event = $this->manager()->driver('paytabs')->parseWebhook($body, ['signature' => $sig]);
        $this->assertSame('TST1:A', $event->eventId);
        $this->assertSame(PaymentStatus::Paid, $event->status);

        $this->expectException(InvalidWebhookSignature::class);
        $this->manager()->driver('paytabs')->parseWebhook($body.' ', ['signature' => $sig]);
    }

    private function stripeHeader(string $body, ?int $time = null, string $secret = 'whsec_test'): array
    {
        $t = $time ?? time();

        return ['stripe-signature' => "t={$t},v1=".hash_hmac('sha256', "{$t}.{$body}", $secret)];
    }

    public function test_stripe_signature(): void
    {
        $body = json_encode(['id' => 'evt_1', 'type' => 'checkout.session.completed', 'data' => ['object' => ['id' => 'cs_1', 'payment_status' => 'paid']]]);

        $event = $this->manager()->driver('stripe')->parseWebhook($body, $this->stripeHeader($body));
        $this->assertSame('evt_1', $event->eventId);
        $this->assertSame('cs_1', $event->gatewayReference);
        $this->assertSame(PaymentStatus::Paid, $event->status);

        $this->expectException(InvalidWebhookSignature::class);
        $this->manager()->driver('stripe')->parseWebhook($body, $this->stripeHeader($body, secret: 'whsec_other'));
    }

    public function test_stripe_rejects_an_old_timestamp(): void
    {
        $body = json_encode(['id' => 'evt_1', 'type' => 'checkout.session.completed', 'data' => ['object' => ['id' => 'cs_1']]]);

        $this->expectException(InvalidWebhookSignature::class);
        $this->manager()->driver('stripe')->parseWebhook($body, $this->stripeHeader($body, time() - 4000));
    }

    public function test_stripe_event_types_that_are_not_sessions_carry_no_reference(): void
    {
        $body = json_encode(['id' => 'evt_2', 'type' => 'customer.created', 'data' => ['object' => ['id' => 'cus_1']]]);

        $event = $this->manager()->driver('stripe')->parseWebhook($body, $this->stripeHeader($body));
        $this->assertNull($event->gatewayReference);
        $this->assertNull($event->status);
    }
}

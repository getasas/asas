<?php

declare(strict_types=1);

namespace Modules\Payments\Tests;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Payments\Exceptions\GatewayError;
use Modules\Payments\Models\PaymentEvent;
use Modules\Payments\Support\PayloadScrubber;

require_once __DIR__.'/PaymentsTestCase.php';

/** The value that authenticates a webhook, and personal data, are never stored and never put in an error message. */
final class PayloadScrubTest extends PaymentsTestCase
{
    public function test_moyasar_secret_token_and_personal_data_are_not_stored(): void
    {
        $payment = $this->makePayment('moyasar', 'inv_1');
        Http::fake(['api.moyasar.com/*' => Http::response(['id' => 'inv_1', 'status' => 'paid', 'amount' => 5000, 'currency' => 'SAR'])]);

        $body = json_encode([
            'id'           => 'evt_1',
            'type'         => 'payment_paid',
            'secret_token' => 'moyasar-hook-secret',
            'data'         => ['id' => 'pay_1', 'invoice_id' => 'inv_1', 'status' => 'paid', 'amount' => 5000, 'source' => ['name' => 'Card Holder', 'number' => '4111-11XX-XXXX-1111'], 'metadata' => ['customer_email' => 'a@b.test', 'reference' => $payment->reference]],
        ]);

        $this->webhook('moyasar', $body)->assertOk()->assertJsonPath('data.result', 'processed');

        $stored = PaymentEvent::query()->sole()->payload;
        $this->assertArrayNotHasKey('secret_token', $stored);
        $this->assertArrayNotHasKey('source', $stored['data']);
        $this->assertArrayNotHasKey('customer_email', $stored['data']['metadata']);
        $this->assertSame('inv_1', $stored['data']['invoice_id']);
        $this->assertSame($payment->reference, $stored['data']['metadata']['reference']);
        $this->assertStringNotContainsString('moyasar-hook-secret', (string) DB::table('payment_events')->value('payload'));
    }

    public function test_strip_and_mask_match_keys_at_any_depth_and_any_spelling(): void
    {
        $payload = ['id' => 'x', 'Signature' => 's', 'a' => ['CustomerEmail' => 'e', 'buyer_phone' => 'p', 'amount' => 10, 'customer' => ['givenName' => 'n']]];

        $this->assertSame(['id' => 'x', 'a' => ['amount' => 10]], PayloadScrubber::strip($payload));
        $this->assertSame(['id' => 'x', 'Signature' => '***', 'a' => ['CustomerEmail' => '***', 'buyer_phone' => '***', 'amount' => 10, 'customer' => '***']], PayloadScrubber::mask($payload));
    }

    public function test_the_command_and_the_migration_scrub_rows_stored_before_and_a_second_run_changes_nothing(): void
    {
        DB::table('payment_events')->insert([
            'driver'  => 'moyasar', 'event_id' => 'old_1', 'type' => 'payment_paid', 'created_at' => now(),
            'payload' => json_encode(['id' => 'old_1', 'secret_token' => 'leaked', 'data' => ['id' => 'pay_9']]),
        ]);

        $this->artisan('payments:scrub-webhook-secrets')->expectsOutputToContain('Scrubbed 1')->assertSuccessful();
        $this->assertSame(['id' => 'old_1', 'data' => ['id' => 'pay_9']], json_decode((string) DB::table('payment_events')->value('payload'), true));

        $this->artisan('payments:scrub-webhook-secrets')->expectsOutputToContain('Scrubbed 0')->assertSuccessful();
    }

    public function test_a_gateway_error_message_masks_the_body(): void
    {
        Http::fake(['api.moyasar.com/*' => Http::response(['message' => 'bad', 'customer' => ['email' => 'a@b.test']], 422)]);

        try {
            $this->manager()->driver('moyasar')->fetchStatus($this->makePayment('moyasar', 'inv_2'));
            $this->fail('GatewayError expected');
        } catch (GatewayError $e) {
            $this->assertStringContainsString('HTTP 422', $e->context['detail']);
            $this->assertStringNotContainsString('a@b.test', $e->context['detail']);
        }
    }
}

<?php

declare(strict_types=1);

namespace Modules\Payments\Tests;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Services\WebhookInbox;

require_once __DIR__.'/PaymentsTestCase.php';

/**
 * A webhook event runs to `processed` once. A delivery that could not settle the payment (the gateway said
 * pending, or was down) leaves it re-runnable, so the gateway's next delivery of the same event settles it.
 */
final class WebhookClaimTest extends PaymentsTestCase
{
    private function moyasarHook(string $eventId = 'evt_1', string $invoice = 'inv_1'): string
    {
        return (string) json_encode(['id' => $eventId, 'type' => 'payment_paid', 'secret_token' => 'moyasar-hook-secret', 'data' => ['id' => 'pay_1', 'invoice_id' => $invoice, 'status' => 'paid']]);
    }

    private function eventStatus(string $eventId = 'evt_1'): ?string
    {
        return DB::table('payment_events')->where('event_id', $eventId)->value('status');
    }

    public function test_a_pending_answer_leaves_the_event_rerunnable_and_the_redelivery_settles_it(): void
    {
        $payment = $this->makePayment('moyasar', 'inv_1');
        Http::fakeSequence('api.moyasar.com/*')
            ->push(['id' => 'inv_1', 'status' => 'initiated', 'amount' => 5000, 'currency' => 'SAR'])
            ->push(['id' => 'inv_1', 'status' => 'paid', 'amount' => 5000, 'currency' => 'SAR']);

        $this->webhook('moyasar', $this->moyasarHook())->assertOk()->assertJsonPath('data.result', 'pending');
        $this->assertSame(WebhookInbox::FAILED, $this->eventStatus());
        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);

        $this->webhook('moyasar', $this->moyasarHook())->assertOk()->assertJsonPath('data.result', 'processed');
        $this->assertSame(WebhookInbox::PROCESSED, $this->eventStatus());
        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);

        $this->webhook('moyasar', $this->moyasarHook())->assertOk()->assertJsonPath('data.result', 'duplicate');
        $this->assertSame(1, DB::table('payment_events')->count());
    }

    public function test_a_gateway_failure_marks_the_event_failed_answers_an_error_and_the_retry_runs_it(): void
    {
        $payment = $this->makePayment('moyasar', 'inv_1');
        Http::fakeSequence('api.moyasar.com/*')
            ->push(['message' => 'down'], 503)
            ->push(['id' => 'inv_1', 'status' => 'paid', 'amount' => 5000, 'currency' => 'SAR']);

        $this->assertGreaterThanOrEqual(500, $this->webhook('moyasar', $this->moyasarHook())->status());
        $this->assertSame(WebhookInbox::FAILED, $this->eventStatus());
        $this->assertNotNull(DB::table('payment_events')->value('error'));

        $this->webhook('moyasar', $this->moyasarHook())->assertOk()->assertJsonPath('data.result', 'processed');
        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);
    }

    public function test_an_event_held_by_another_delivery_answers_409_until_it_is_stale(): void
    {
        $payment = $this->makePayment('moyasar', 'inv_1');
        Http::fake(['api.moyasar.com/*' => Http::response(['id' => 'inv_1', 'status' => 'paid', 'amount' => 5000, 'currency' => 'SAR'])]);

        DB::table('payment_events')->insert(['driver' => 'moyasar', 'event_id' => 'evt_1', 'status' => WebhookInbox::PROCESSING, 'created_at' => now(), 'updated_at' => now()]);

        $this->webhook('moyasar', $this->moyasarHook())->assertStatus(409)->assertJsonPath('data.result', 'in_flight');
        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
        Http::assertNothingSent();

        DB::table('payment_events')->update(['updated_at' => now()->subSeconds(301)]); // the worker that held it died

        $this->webhook('moyasar', $this->moyasarHook())->assertOk()->assertJsonPath('data.result', 'processed');
        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);
    }

    public function test_an_event_about_an_unknown_payment_is_processed_and_ignored(): void
    {
        Http::fake();

        $this->webhook('moyasar', $this->moyasarHook('evt_9', 'inv_unknown'))->assertOk()->assertJsonPath('data.result', 'ignored');
        $this->assertSame(WebhookInbox::PROCESSED, $this->eventStatus('evt_9'));
        Http::assertNothingSent();
    }
}

<?php

declare(strict_types=1);

namespace Modules\Payments\Tests;

use App\Support\Money;
use Modules\Payments\Exceptions\CurrencyNotAllowed;
use Modules\Payments\Models\Payment;
use Modules\Payments\Models\PaymentCard;
use Modules\Payments\Services\PaymentService;

require_once __DIR__.'/PaymentsTestCase.php';

/** The payment currency is the project's (config project.currency), never the client's choice. */
final class PaymentCurrencyTest extends PaymentsTestCase
{
    private function pay(array $body, string $key)
    {
        return $this->actingAsUser($this->user)->postJson('/api/v1/client/payments', $body, ['Idempotency-Key' => $key]);
    }

    public function test_a_request_in_another_currency_is_refused(): void
    {
        $this->pay(['amount' => 1000, 'currency' => 'USD'], 'cur-key-0001')->assertStatus(422)->assertSee('SAR only');
        $this->pay(['amount' => 1000, 'currency' => 'usd'], 'cur-key-0002')->assertStatus(422);

        $this->assertSame(0, Payment::query()->count());
    }

    public function test_the_project_currency_is_used_when_the_request_sends_none_or_the_same(): void
    {
        $this->pay(['amount' => 1000], 'cur-key-0003')->assertCreated()->assertJsonPath('data.currency', 'SAR');
        $this->pay(['amount' => 1000, 'currency' => 'sar'], 'cur-key-0004')->assertCreated()->assertJsonPath('data.currency', 'SAR');
    }

    public function test_the_payments_module_has_no_currency_of_its_own(): void
    {
        // An old payments-only currency setting must not change what the customer is charged in.
        config(['payments.currency' => 'USD', 'project.currency' => 'SAR']);

        $this->pay(['amount' => 1000], 'cur-key-0005')->assertCreated()->assertJsonPath('data.currency', 'SAR');
    }

    public function test_the_service_refuses_money_in_another_currency(): void
    {
        $this->expectException(CurrencyNotAllowed::class);

        try {
            app(PaymentService::class)->create(Money::ofMinor(5000, 'USD'), 'cur-svc-1', $this->user);
        } finally {
            $this->assertSame(0, Payment::query()->count());
        }
    }

    public function test_a_saved_card_charge_in_another_currency_is_refused(): void
    {
        config(['payments.saved_cards' => 'on']);
        $card = PaymentCard::query()->forceCreate([
            'user_id'      => $this->user->getKey(), 'driver' => 'stub', 'token' => 'tok_x', 'token_hash' => sha1('tok_x'),
            'brand'        => 'visa', 'last4' => '4242', 'exp_month' => 12, 'exp_year' => (int) now()->addYear()->format('Y'),
            'consented_at' => now(), 'consent_version' => '1',
        ]);

        $this->expectException(CurrencyNotAllowed::class);

        try {
            app(PaymentService::class)->chargeSaved($card, Money::ofMinor(5000, 'USD'), 'cur-svc-2');
        } finally {
            $this->assertSame(0, Payment::query()->count());
        }
    }
}

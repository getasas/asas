<?php

declare(strict_types=1);

namespace Modules\Payments\Tests;

use App\Models\User;
use App\Support\Money;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Modules\Ledger\AccountType;
use Modules\Ledger\Ledger;
use Modules\Ledger\Platform;
use Modules\Payments\Enums\Feature;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Events\PaymentFailed;
use Modules\Payments\Events\PaymentPaid;
use Modules\Payments\Exceptions\CardNotAllowed;
use Modules\Payments\Exceptions\DriverUnavailable;
use Modules\Payments\Exceptions\NotSupported;
use Modules\Payments\Exceptions\PaymentsMisconfigured;
use Modules\Payments\Models\Payment;
use Modules\Payments\Models\PaymentCard;
use Modules\Payments\Services\GatewayManager;
use Modules\Payments\Services\PaymentService;

require_once __DIR__.'/PaymentsTestCase.php';

/** Saved cards: save with consent, charge later without the customer, the driver requests, the production gate, the endpoints. Http::fake only. */
final class SavedCardTest extends PaymentsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['payments.saved_cards' => 'on', 'project.vat_rate' => '15']);
    }

    private function service(): PaymentService
    {
        return app(PaymentService::class);
    }

    private static function sar(int $minor): Money
    {
        return Money::ofMinor($minor, 'SAR');
    }

    /** A paid payment that saved a stub card for the user. */
    private function savedCard(string $reference = 'first'): PaymentCard
    {
        $payment = $this->service()->create(self::sar(5000), $reference, $this->user, null, ['save_card' => true, 'consent' => true]);
        $payment->forceFill(['meta' => array_merge($payment->meta, ['stub_status' => 'paid'])])->save();
        $this->service()->refresh($payment);

        return PaymentCard::query()->where('user_id', $this->user->getKey())->firstOrFail();
    }

    public function test_the_stub_webhook_alone_saves_the_card_and_a_later_fetch_does_not_add_a_second(): void
    {
        $payment = $this->service()->create(self::sar(5000), 'hook-card', $this->user, null, ['save_card' => true, 'consent' => true]);
        $body    = json_encode(['id' => 'evt-card', 'payment' => $payment->gateway_reference, 'status' => 'paid']);

        $this->webhook('stub', $body, ['x-stub-signature' => hash_hmac('sha256', $body, (string) config('app.key'))])
            ->assertOk()->assertJsonPath('data.result', 'processed');

        $card = PaymentCard::query()->where('user_id', $this->user->getKey())->firstOrFail();
        $this->assertSame(['visa', '4242'], [$card->brand, $card->last4]);
        $this->assertNotNull($card->consented_at);

        $payment->refresh()->forceFill(['meta' => array_merge($payment->meta, ['stub_status' => 'paid'])])->save();
        $this->service()->refresh($payment);
        $this->assertSame(1, PaymentCard::query()->count(), 'the same card, not a second one');
    }

    public function test_a_stub_webhook_for_a_payment_that_did_not_ask_to_save_keeps_no_card(): void
    {
        $payment = $this->service()->create(self::sar(5000), 'hook-nocard', $this->user);
        $body    = json_encode(['id' => 'evt-nocard', 'payment' => $payment->gateway_reference, 'status' => 'paid']);

        $this->webhook('stub', $body, ['x-stub-signature' => hash_hmac('sha256', $body, (string) config('app.key'))])->assertOk();

        $this->assertSame(0, PaymentCard::query()->count());
    }

    public function test_a_paid_payment_that_asked_to_save_keeps_the_card_with_its_consent(): void
    {
        $card = $this->savedCard();

        $this->assertSame('visa', $card->brand);
        $this->assertSame('4242', $card->last4);
        $this->assertSame('1', $card->consent_version);
        $this->assertNotNull($card->consented_at);
        $this->assertSame('stub', $card->driver);
        $this->assertNotSame($card->token, (string) \DB::table('payment_cards')->value('token'), 'the token is encrypted at rest');
        $this->assertArrayNotHasKey('token', $card->toArray());
    }

    public function test_saving_needs_the_option_a_customer_and_consent(): void
    {
        config(['payments.saved_cards' => 'off']);

        try {
            $this->service()->create(self::sar(5000), 'a', $this->user, null, ['save_card' => true, 'consent' => true]);
            $this->fail('saved-cards is off');
        } catch (CardNotAllowed $e) {
            $this->assertSame('PAYMENT_CARD_NOT_ALLOWED', $e->errorCode);
        }

        config(['payments.saved_cards' => 'on']);

        $this->expectException(CardNotAllowed::class);
        $this->service()->create(self::sar(5000), 'b', $this->user, null, ['save_card' => true]); // no consent
    }

    public function test_a_payment_that_did_not_ask_to_save_keeps_nothing(): void
    {
        $payment = $this->service()->create(self::sar(5000), 'plain', $this->user);
        $payment->forceFill(['meta' => ['stub_status' => 'paid']])->save();
        $this->service()->refresh($payment);

        $this->assertSame(0, PaymentCard::query()->count());
    }

    public function test_charging_a_saved_card_pays_and_the_same_reference_charges_once(): void
    {
        $card = $this->savedCard();
        Event::fake([PaymentPaid::class]);

        $one = $this->service()->chargeSaved($card, self::sar(2500), 'renew-1');
        $two = $this->service()->chargeSaved($card, self::sar(2500), 'renew-1');

        $this->assertSame(PaymentStatus::Paid, $one->status);
        $this->assertSame($one->getKey(), $two->getKey());
        $this->assertSame(1, (int) Cache::get('payments.stub.charge_calls.renew-1'));
        $this->assertSame($card->getKey(), $one->meta['saved_card_id']);
        $this->assertSame($this->user->getKey(), $one->user_id);
        Event::assertDispatchedTimes(PaymentPaid::class, 1);
    }

    public function test_a_declined_card_is_a_failed_payment_not_an_exception(): void
    {
        $card = $this->savedCard();
        Event::fake([PaymentFailed::class]);

        $payment = $this->service()->chargeSaved($card, self::sar(2500), 'declined-1', null, ['meta' => ['stub_charge' => 'declined']]);

        $this->assertSame(PaymentStatus::Failed, $payment->status);
        Event::assertDispatched(PaymentFailed::class);
    }

    public function test_the_stub_charge_answer_comes_from_the_env_key_through_config(): void
    {
        $this->assertStringContainsString("env('PAYMENTS_STUB_CHARGE', 'paid')", (string) file_get_contents(dirname(__DIR__).'/config/payments.php'));
        $this->assertSame('paid', config('payments.stub_charge'));

        $card = $this->savedCard();
        config(['payments.stub_charge' => 'declined']);

        $this->assertSame(PaymentStatus::Failed, $this->service()->chargeSaved($card, self::sar(2500), 'env-declined-1')->status);
    }

    public function test_a_refused_charge_is_recorded_failed_and_an_answer_that_never_came_stays_pending_flagged(): void
    {
        $card = $this->savedCard();

        $refused = $this->service()->chargeSaved($card, self::sar(2500), 'refused-1', null, ['meta' => ['stub_charge' => 'refused']]);
        $doubt   = $this->service()->chargeSaved($card, self::sar(2500), 'doubt-1', null, ['meta' => ['stub_charge' => 'timeout']]);

        $this->assertSame(PaymentStatus::Failed, $refused->status);
        $this->assertSame(PaymentStatus::Pending, $doubt->status);
        $this->assertTrue($doubt->meta['charge_in_doubt']);
        $this->assertSame($doubt->getKey(), $this->service()->chargeSaved($card, self::sar(2500), 'doubt-1')->getKey(), 'the reference is not charged again');
        $this->assertSame(1, (int) Cache::get('payments.stub.charge_calls.doubt-1'));
    }

    public function test_an_expired_card_is_refused_before_anything_is_created(): void
    {
        $card = $this->savedCard();
        \DB::table('payment_cards')->update(['exp_month' => 1, 'exp_year' => 2020]);

        $this->expectException(CardNotAllowed::class);

        try {
            $this->service()->chargeSaved($card->refresh(), self::sar(2500), 'old-1');
        } finally {
            $this->assertNull(Payment::query()->where('reference', 'old-1')->first());
        }
    }

    public function test_the_charge_needs_the_option_on(): void
    {
        $card = $this->savedCard();
        config(['payments.saved_cards' => 'off']);

        $this->expectException(CardNotAllowed::class);
        $this->service()->chargeSaved($card, self::sar(2500), 'off-1');
    }

    public function test_a_sale_with_vat_is_posted_as_sales_and_vat_payable_and_refunded_in_pieces(): void
    {
        $card    = $this->savedCard();
        $payment = $this->service()->chargeSaved($card, self::sar(11500), 'sale-1', null, ['meta' => ['sale' => ['vat_rate' => '15', 'net_minor' => 10000]]]);
        $ledger  = app(Ledger::class);

        $this->assertSame(10000, $ledger->balance(new Platform, 'sales', 'SAR')->minor - $this->priorSales());
        $this->assertSame(1500, $ledger->balance(new Platform, AccountType::VAT_PAYABLE, 'SAR')->minor);

        $this->service()->refund($payment, 'sale-1:r1', self::sar(5750));
        $this->service()->refund($payment->refresh(), 'sale-1:r2', self::sar(5750));

        $this->assertSame(0, $ledger->balance(new Platform, AccountType::VAT_PAYABLE, 'SAR')->minor, 'the pieces give back exactly the VAT of the sale');
        $this->assertSame(0, $ledger->balance(new Platform, AccountType::REFUNDS, 'SAR')->minor);
    }

    private function priorSales(): int
    {
        return 5000; // the card's first payment (no vat hint) posted its whole amount to sales
    }

    public function test_a_hint_that_does_not_add_up_is_ignored_and_the_whole_amount_is_sales(): void
    {
        $card = $this->savedCard();
        $this->service()->chargeSaved($card, self::sar(11500), 'sale-2', null, ['meta' => ['sale' => ['vat_rate' => '15', 'net_minor' => 9999]]]);

        $this->assertSame(0, app(Ledger::class)->balance(new Platform, AccountType::VAT_PAYABLE, 'SAR')->minor);
    }

    public function test_the_card_endpoints_list_and_delete_only_the_owners_cards(): void
    {
        $card  = $this->savedCard();
        $other = $this->makeOtherUserCard();

        $list = $this->actingAsUser($this->user)->getJson('/api/v1/client/payment-cards')->assertOk()->json('data');

        $this->assertCount(1, $list);
        $this->assertSame($card->getKey(), $list[0]['id']);
        $this->assertArrayNotHasKey('token', $list[0]);

        $this->actingAsUser($this->user)->deleteJson('/api/v1/client/payment-cards/'.$other->getKey())->assertNotFound();
        $this->actingAsUser($this->user)->deleteJson('/api/v1/client/payment-cards/'.$card->getKey())->assertOk();
        $this->assertSame(1, PaymentCard::query()->count());
    }

    public function test_the_card_endpoints_answer_422_while_the_option_is_off(): void
    {
        config(['payments.saved_cards' => 'off']);

        $this->actingAsUser($this->user)->getJson('/api/v1/client/payment-cards')->assertStatus(422)->assertJsonPath('data.error_code', 'PAYMENT_CARD_NOT_ALLOWED');
    }

    public function test_the_payment_endpoint_saves_a_card_only_with_consent(): void
    {
        $this->actingAsUser($this->user)->postJson('/api/v1/client/payments', ['amount' => 5000, 'save_card' => true], ['Idempotency-Key' => '3f8e1c5a-6b0d-4a52-9f3e-1a2b3c4d5e61'])->assertStatus(422);
        $this->actingAsUser($this->user)->postJson('/api/v1/client/payments', ['amount' => 5000, 'save_card' => true, 'consent' => true], ['Idempotency-Key' => '7a9d2e4b-1c3f-4e6a-8b0d-2c3d4e5f6a72'])->assertCreated();

        $this->assertTrue(Payment::query()->where('reference', 'like', '%7a9d2e4b%')->firstOrFail()->meta['save_card']);
    }

    private function makeOtherUserCard(): PaymentCard
    {
        $user = User::query()->create(['full_name' => 'Other', 'email' => 'other@example.test', 'is_active' => true, 'user_type' => 'client']);

        return PaymentCard::query()->forceCreate([
            'user_id' => $user->getKey(), 'driver' => 'stub', 'token' => 'tok_other', 'token_hash' => sha1('tok_other'), 'consented_at' => now(), 'consent_version' => '1',
        ]);
    }

    // ---- the gateways: request shape and the card read from the answer (Http::fake only) ----

    public function test_tap_saves_the_card_and_charges_it_with_a_token_made_from_it(): void
    {
        config(['payments.driver' => 'tap']);
        Http::fake([
            'api.tap.company/v2/charges*' => Http::sequence()
                ->push(['id' => 'chg_1', 'status' => 'INITIATED', 'transaction' => ['url' => 'https://tap.test/pay']], 200)
                ->push(['id' => 'chg_1', 'status' => 'CAPTURED', 'amount' => 50, 'currency' => 'SAR', 'card' => ['id' => 'card_1', 'brand' => 'VISA', 'last_four' => '4242', 'exp_month' => 5, 'exp_year' => 30], 'customer' => ['id' => 'cus_1'], 'payment_agreement' => ['id' => 'agr_1']], 200)
                ->push(['id' => 'chg_2', 'status' => 'CAPTURED', 'amount' => 25, 'currency' => 'SAR'], 200),
            'api.tap.company/v2/tokens' => Http::response(['id' => 'tok_1'], 200),
        ]);

        $payment = $this->service()->create(self::sar(5000), 'tap-first', $this->user, null, ['save_card' => true, 'consent' => true]);
        $this->service()->refresh($payment);

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/charges') && $r['save_card'] === true);

        $card = PaymentCard::query()->firstOrFail();
        $this->assertSame(['card_1', 'cus_1', 'visa', '4242', 5, 2030], [$card->token, $card->customer_ref, $card->brand, $card->last4, $card->exp_month, $card->exp_year]);

        $charged = $this->service()->chargeSaved($card, self::sar(2500), 'tap-renew');

        $this->assertSame(PaymentStatus::Paid, $charged->status);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/tokens') && $r['saved_card'] === ['card_id' => 'card_1', 'customer_id' => 'cus_1']);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/charges') && ($r['source']['id'] ?? null) === 'tok_1' && $r['customer']['id'] === 'cus_1'
                                                                                 && $r['amount']                 === '25.00' && $r['customer_initiated'] === false && $r['payment_agreement']['id'] === 'agr_1');
    }

    public function test_moyasar_saves_through_the_form_and_charges_the_token_with_a_stable_given_id(): void
    {
        config(['payments.driver' => 'moyasar', 'payments.drivers.moyasar.publishable_key' => 'pk_test']);
        Http::fake([
            'api.moyasar.com/v1/payments/*' => Http::response(['id' => 'pay_1', 'status' => 'paid', 'amount' => 5000, 'currency' => 'SAR', 'source' => ['type' => 'creditcard', 'company' => 'visa', 'number' => 'XXXX-XXXX-XXXX-4242', 'token' => 'token_1']], 200),
            'api.moyasar.com/v1/payments'   => Http::response(['id' => 'pay_2', 'status' => 'paid', 'amount' => 2500, 'currency' => 'SAR'], 200),
        ]);

        $first = $this->service()->create(self::sar(5000), 'moy-first', $this->user, null, ['save_card' => true, 'consent' => true]);

        $this->assertTrue($first->meta['client']['credit_card']['save_card']);
        $this->assertFalse($first->meta['client']['credit_card']['manual']);

        $this->service()->refresh($first);
        $card = PaymentCard::query()->firstOrFail();
        $this->assertSame(['token_1', 'visa', '4242'], [$card->token, $card->brand, $card->last4]);

        $charged = $this->service()->chargeSaved($card, self::sar(2500), 'moy-renew');

        $this->assertSame(PaymentStatus::Paid, $charged->status);
        $this->assertSame('pay_2', $charged->gateway_reference);
        Http::assertSent(fn (Request $r) => $r->url()                                                           === 'https://api.moyasar.com/v1/payments' && $r['source'] === ['type' => 'token', 'token' => 'token_1', '3ds' => false, 'manual' => false]
                                                                                                && $r['amount'] === 2500 && preg_match('/^[0-9a-f-]{36}$/', $r['given_id']) === 1);
    }

    public function test_a_gateway_4xx_on_a_saved_charge_is_a_failed_payment_and_a_timeout_stays_pending(): void
    {
        config(['payments.driver' => 'moyasar']);
        $card = PaymentCard::query()->forceCreate(['user_id' => $this->user->getKey(), 'driver' => 'moyasar', 'token' => 't', 'token_hash' => sha1('t'), 'consented_at' => now(), 'consent_version' => '1']);
        Http::fake(['api.moyasar.com/*' => Http::sequence()->push(['message' => 'card refused'], 422)->push(['message' => 'down'], 503)]);

        $this->assertSame(PaymentStatus::Failed, $this->service()->chargeSaved($card, self::sar(2500), 'g-1')->status);
        $this->assertSame(PaymentStatus::Pending, $this->service()->chargeSaved($card, self::sar(2500), 'g-2')->status);
    }

    public function test_drivers_that_cannot_charge_a_saved_card_say_so_and_boot_refuses_the_option(): void
    {
        $this->assertSame(['stub', 'moyasar', 'tap'], GatewayManager::driversWith(Feature::ChargeSaved));

        config(['payments.driver' => 'stripe']);
        $this->assertNotEmpty(GatewayManager::configErrors());

        $this->expectException(NotSupported::class);
        $this->manager()->driver('stripe', Feature::ChargeSaved);
    }

    public function test_production_refuses_the_feature_until_it_is_listed_as_tested(): void
    {
        config(['payments.driver' => 'tap']);
        $this->app['env'] = 'production';

        try {
            $this->manager()->driver('tap', Feature::ChargeSaved);
            $this->fail('tap:charge_saved is not tested');
        } catch (DriverUnavailable) {
            $this->assertTrue(true);
        }

        config(['payments.tested' => 'tap:charge_saved']);
        $this->assertSame('tap', $this->manager()->driver('tap', Feature::ChargeSaved)->name());
    }

    public function test_a_misconfigured_option_value_is_refused(): void
    {
        config(['payments.saved_cards' => 'maybe']);

        $this->assertNotEmpty(GatewayManager::configErrors());
        $this->assertInstanceOf(PaymentsMisconfigured::class, new PaymentsMisconfigured(GatewayManager::configErrors()));
    }
}

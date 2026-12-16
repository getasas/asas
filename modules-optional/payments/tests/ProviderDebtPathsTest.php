<?php

declare(strict_types=1);

namespace Modules\Payments\Tests;

use App\Support\Money;
use Modules\Ledger\AccountType;
use Modules\Ledger\Ledger;
use Modules\Ledger\Models\LedgerEntry;
use Modules\Ledger\Platform;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Exceptions\ChargebackNotAllowed;
use Modules\Payments\Exceptions\RefundNotAllowed;
use Modules\Payments\Models\Payment;
use Modules\Payments\Models\PaymentChargeback;
use Modules\Payments\Models\PaymentDestination;
use Modules\Payments\Models\PaymentRefund;
use Modules\Payments\Services\Chargebacks;
use Modules\Payments\Services\GatewayManager;
use Modules\Payments\Services\PaymentLedger;
use Modules\Payments\Services\PaymentService;
use Modules\Payments\Services\RefundCorrections;
use Modules\Payments\Support\PaymentResult;

require_once __DIR__.'/PaymentsTestCase.php';

/**
 * The paths where a provider can come to owe the platform, and the ones where it must not (council
 * 2026-12-13-provider-debt): a split refund lowers earnings, never both earnings and a debt; a chargeback and a refund
 * share the platform took on are debts; the chargeback fee is the platform's; a won dispute posts it all back.
 */
final class ProviderDebtPathsTest extends PaymentsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['project.vat_rate' => '15', 'payments.split' => 'on']);
    }

    private static function sar(int $minor): Money
    {
        return Money::ofMinor($minor, 'SAR');
    }

    private function service(): PaymentService
    {
        return app(PaymentService::class);
    }

    private function chargebacks(): Chargebacks
    {
        return app(Chargebacks::class);
    }

    /** 100.00: A 33.33, B 50.00, the platform 16.67 (commission 14.50, VAT 2.17). */
    private function splitPayment(string $reference = 'order-cb'): Payment
    {
        $split   = [['destination' => 'dest_A', 'amount' => self::sar(3333)], ['destination' => 'dest_B', 'amount' => self::sar(5000)]];
        $payment = $this->service()->create(self::sar(10000), $reference, $this->user, null, [], $split);

        return $this->service()->apply($payment, new PaymentResult(PaymentStatus::Paid));
    }

    private function balance(string $type, ?PaymentDestination $owner = null): int
    {
        return app(Ledger::class)->balance($owner ?? new Platform, $type, 'SAR')->minor;
    }

    private function dest(string $destination): PaymentDestination
    {
        return PaymentDestination::query()->where(['driver' => 'stub', 'destination' => $destination])->firstOrFail();
    }

    /** @return list<string> */
    private function keys(string $prefix): array
    {
        return LedgerEntry::query()->where('idempotency_key', 'like', $prefix.'%')->orderBy('id')->pluck('idempotency_key')->all();
    }

    private function verify(): void
    {
        $this->artisan('ledger:verify')->assertExitCode(0);
    }

    public function test_a_chargeback_makes_each_provider_owe_its_own_share_and_the_fee_is_the_platforms(): void
    {
        $payment    = $this->splitPayment();
        $chargeback = $this->chargebacks()->record($payment, 'dp-1', null, 1500, 'Fraud');

        $this->assertSame(['chargeback:dp-1', 'chargeback:dp-1:to:dest_A', 'chargeback:dp-1:to:dest_B', 'chargeback:dp-1:platform', 'chargeback:dp-1:fee'], $this->keys('chargeback:'));
        $this->assertSame(PaymentChargeback::LOST, $chargeback->status);
        $this->assertSame(10000, $chargeback->amount);

        // The gateway took it from the platform: the earnings stay, each provider owes its share.
        $this->assertSame(3333, $this->balance(AccountType::EARNINGS, $this->dest('dest_A')));
        $this->assertSame(5000, $this->balance(AccountType::EARNINGS, $this->dest('dest_B')));
        $this->assertSame(3333, $this->balance(AccountType::PROVIDER_OWES, $this->dest('dest_A')));
        $this->assertSame(5000, $this->balance(AccountType::PROVIDER_OWES, $this->dest('dest_B')));
        // The platform's part reverses its commission and the VAT on it; the fee is the platform's cost.
        $this->assertSame(0, $this->balance(AccountType::COMMISSION));
        $this->assertSame(0, $this->balance(AccountType::VAT_PAYABLE));
        $this->assertSame(0, $this->balance(PaymentLedger::CHARGEBACKS));
        $this->assertSame(1500, $this->balance(AccountType::GATEWAY_FEES));
        $this->assertSame(-1500, $this->balance(AccountType::RECEIVABLE));
        $this->assertSame('payment.chargeback_split', LedgerEntry::query()->where('idempotency_key', 'chargeback:dp-1:platform')->value('kind'));

        $payment->refresh();
        $this->assertSame(0, $payment->refundableMinor());
        $this->assertSame(3333, (int) $payment->splits()->where('destination', 'dest_A')->value('charged_back_amount'));
        $this->verify();
    }

    public function test_a_partial_chargeback_is_shared_pro_rata_and_limits_later_refunds(): void
    {
        $payment = $this->splitPayment();
        $this->chargebacks()->record($payment, 'dp-2', self::sar(3000));

        $this->assertSame(999, $this->balance(AccountType::PROVIDER_OWES, $this->dest('dest_A')));
        $this->assertSame(1500, $this->balance(AccountType::PROVIDER_OWES, $this->dest('dest_B')));
        $this->assertSame(1450 - 436, $this->balance(AccountType::COMMISSION));
        $this->assertSame(217 - 65, $this->balance(AccountType::VAT_PAYABLE));
        $this->assertSame(7000, $payment->refresh()->refundableMinor());

        $this->expectException(RefundNotAllowed::class);
        $this->service()->refund($payment, 'rf-over', self::sar(7001));
    }

    public function test_a_chargeback_after_a_refund_takes_only_what_is_left(): void
    {
        $payment = $this->splitPayment();
        $this->service()->refund($payment, 'rf-first', self::sar(3000));
        $this->chargebacks()->record($payment->refresh(), 'dp-3');

        // The refund lowered earnings; the chargeback is a debt for the rest of each share, never both for the same money.
        $this->assertSame(3333 - 999, $this->balance(AccountType::EARNINGS, $this->dest('dest_A')));
        $this->assertSame(3333 - 999, $this->balance(AccountType::PROVIDER_OWES, $this->dest('dest_A')));
        $this->assertSame(5000 - 1500, $this->balance(AccountType::PROVIDER_OWES, $this->dest('dest_B')));
        $this->assertSame(0, $this->balance(AccountType::COMMISSION));
        $this->assertSame(0, $this->balance(AccountType::VAT_PAYABLE));
        $this->assertSame(0, $payment->refresh()->refundableMinor());
        $this->verify();
    }

    public function test_a_won_dispute_posts_everything_back_but_the_fee_once(): void
    {
        $payment    = $this->splitPayment();
        $chargeback = $this->chargebacks()->record($payment, 'dp-4', null, 1500);

        $this->chargebacks()->won($chargeback);
        $entries = LedgerEntry::query()->count();
        $this->chargebacks()->won($chargeback); // twice: nothing more

        $this->assertSame($entries, LedgerEntry::query()->count());
        $this->assertSame(PaymentChargeback::WON, $chargeback->refresh()->status);
        $this->assertSame(0, $this->balance(AccountType::PROVIDER_OWES, $this->dest('dest_A')));
        $this->assertSame(0, $this->balance(AccountType::PROVIDER_OWES, $this->dest('dest_B')));
        $this->assertSame(1450, $this->balance(AccountType::COMMISSION));
        $this->assertSame(217, $this->balance(AccountType::VAT_PAYABLE));
        $this->assertSame(1500, $this->balance(AccountType::GATEWAY_FEES));
        $this->assertSame(10000 - 1500, $this->balance(AccountType::RECEIVABLE));
        $this->assertSame(10000, $payment->refresh()->refundableMinor());
        $this->assertSame('payment.chargeback_won', LedgerEntry::query()->where('idempotency_key', 'chargeback:dp-4:platform:won')->value('kind'));
        $this->verify();
    }

    public function test_a_chargeback_without_a_split_gives_back_the_sale(): void
    {
        config(['payments.split' => 'off']);
        $payment = $this->service()->apply($this->service()->create(self::sar(11500), 'order-sale', $this->user), new PaymentResult(PaymentStatus::Paid));

        $this->chargebacks()->record($payment, 'dp-5');

        $this->assertSame(['chargeback:dp-5', 'chargeback:dp-5:platform'], $this->keys('chargeback:'));
        $this->assertSame('payment.sale_chargeback', LedgerEntry::query()->where('idempotency_key', 'chargeback:dp-5:platform')->value('kind'));
        $this->assertSame(0, $this->balance('sales'));
        $this->assertSame(0, $this->balance(AccountType::RECEIVABLE));
        $this->verify();
    }

    public function test_the_same_dispute_is_recorded_once_and_another_amount_is_a_conflict(): void
    {
        $payment = $this->splitPayment();
        $first   = $this->chargebacks()->record($payment, 'dp-6', self::sar(3000));
        $entries = LedgerEntry::query()->count();

        $this->assertSame($first->getKey(), $this->chargebacks()->record($payment, 'dp-6', self::sar(3000))->getKey());
        $this->assertSame($first->getKey(), $this->chargebacks()->record($payment, 'dp-6')->getKey());
        $this->assertSame($entries, LedgerEntry::query()->count());
        $this->assertSame(1, PaymentChargeback::query()->count());

        try {
            $this->chargebacks()->record($payment, 'dp-6', self::sar(2000));
            $this->fail('A conflict was expected.');
        } catch (ChargebackNotAllowed $e) {
            $this->assertSame('PAYMENT_REFERENCE_CONFLICT', $e->errorCode);
        }

        $this->expectException(ChargebackNotAllowed::class);
        $this->chargebacks()->record($this->splitPayment('order-other'), 'dp-6', self::sar(3000));
    }

    public function test_a_dashboard_refund_split_posted_by_hand_closes_the_refund_and_makes_only_the_platform_borne_share_a_debt(): void
    {
        $payment = $this->splitPayment('order-dash');
        $payment->forceFill(['meta' => ['stub_refunded' => 3000]])->save();
        $this->service()->refresh($payment);
        $refund = PaymentRefund::query()->where('payment_id', $payment->getKey())->sole();
        $this->assertSame(3000, $this->balance(AccountType::REFUNDS));

        $shares = [
            ['destination' => 'dest_A', 'amount' => self::sar(999), 'borne' => 'provider'],
            ['destination' => 'dest_B', 'amount' => self::sar(1500), 'borne' => 'platform'],
        ];
        app(RefundCorrections::class)->postSplit($refund, $shares);
        $entries = LedgerEntry::query()->count();
        app(RefundCorrections::class)->postSplit($refund, $shares); // a replay: nothing

        $this->assertSame($entries, LedgerEntry::query()->count());
        $this->assertSame(0, $this->balance(AccountType::REFUNDS));
        $this->assertSame(3333 - 999, $this->balance(AccountType::EARNINGS, $this->dest('dest_A')));
        $this->assertSame(0, $this->balance(AccountType::PROVIDER_OWES, $this->dest('dest_A')));
        $this->assertSame(5000, $this->balance(AccountType::EARNINGS, $this->dest('dest_B')));
        $this->assertSame(1500, $this->balance(AccountType::PROVIDER_OWES, $this->dest('dest_B')));
        $this->assertSame(1450 - 436, $this->balance(AccountType::COMMISSION));
        $this->assertSame(217 - 65, $this->balance(AccountType::VAT_PAYABLE));
        $this->assertArrayNotHasKey('split_refund_unknown', $payment->refresh()->meta ?? []);
        $this->verify();

        $this->expectException(ChargebackNotAllowed::class);
        app(RefundCorrections::class)->postSplit($refund, [['destination' => 'dest_A', 'amount' => self::sar(1000)]]);
    }

    public function test_an_app_refund_share_the_platform_bore_moves_from_earnings_to_a_debt_once(): void
    {
        $payment = $this->splitPayment('order-borne');
        $refund  = $this->service()->refund($payment, 'rf-borne', self::sar(3000));

        $entry = app(RefundCorrections::class)->borneByPlatform($refund, 'dest_B', null, 'tap-adj-1', 'Paid out before the refund');
        $again = app(RefundCorrections::class)->borneByPlatform($refund, 'dest_B', null, 'tap-adj-1');

        $this->assertSame($entry->getKey(), $again->getKey());
        $this->assertSame('payment.refund_borne', $entry->kind);
        $this->assertSame(5000, $this->balance(AccountType::EARNINGS, $this->dest('dest_B')));
        $this->assertSame(1500, $this->balance(AccountType::PROVIDER_OWES, $this->dest('dest_B')));
        $this->assertSame(3333 - 999, $this->balance(AccountType::EARNINGS, $this->dest('dest_A')));

        $this->expectException(ChargebackNotAllowed::class);
        app(RefundCorrections::class)->borneByPlatform($refund, 'dest_B', self::sar(1000), 'tap-adj-1');
    }

    public function test_provider_paid_fees_are_refused_with_tap(): void
    {
        config(['payments.fees' => 'provider', 'payments.drivers.tap.secret_key' => 'sk_test_tap']);

        $this->assertNotEmpty(array_filter(GatewayManager::configErrors('tap'), fn (string $e) => str_contains($e, 'PAYMENTS_FEES=provider')));
        $this->assertSame([], array_filter(GatewayManager::configErrors('moyasar'), fn (string $e) => str_contains($e, 'PAYMENTS_FEES')));
    }

    public function test_the_admin_actions_need_their_permission_and_post_once(): void
    {
        $payment = $this->splitPayment('order-http');

        $this->actingAsType('supervisor')->postJson("/api/v1/admin/payments/{$payment->getKey()}/chargebacks", ['reference' => 'dp-http'])->assertForbidden();

        $admin = $this->actingAsType('super_admin');
        $admin->postJson("/api/v1/admin/payments/{$payment->getKey()}/chargebacks", ['reference' => 'dp-http', 'amount' => 3000, 'fee' => 500])
            ->assertCreated()->assertJsonPath('data.amount.minor', 3000)->assertJsonPath('data.status', 'lost');
        $admin->postJson("/api/v1/admin/payments/{$payment->getKey()}/chargebacks", ['reference' => 'dp-http', 'amount' => 3000, 'fee' => 500])->assertCreated();
        $admin->postJson("/api/v1/admin/payments/{$payment->getKey()}/chargebacks", ['reference' => 'dp-http', 'amount' => 2000])->assertStatus(409);
        $this->assertSame(1, PaymentChargeback::query()->count());

        $id = PaymentChargeback::query()->value('id');
        $admin->postJson("/api/v1/admin/payment-chargebacks/{$id}/won")->assertOk()->assertJsonPath('data.status', 'won');

        $refund = $this->service()->refund($payment->refresh(), 'rf-http', self::sar(1000));
        $admin->postJson("/api/v1/admin/payment-refunds/{$refund->getKey()}/borne-by-platform", ['destination' => 'dest_B', 'reference' => 'adj-http'])->assertOk();
        $admin->postJson("/api/v1/admin/payment-refunds/{$refund->getKey()}/split", ['shares' => []])->assertStatus(409);
    }
}

<?php

declare(strict_types=1);

namespace Modules\Payments\Tests;

use App\Support\Money;
use Modules\Ledger\AccountType;
use Modules\Ledger\Ledger;
use Modules\Ledger\Models\LedgerEntry;
use Modules\Ledger\Platform;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Exceptions\PaymentsMisconfigured;
use Modules\Payments\Models\Payment;
use Modules\Payments\Models\PaymentDestination;
use Modules\Payments\Services\GatewayManager;
use Modules\Payments\Services\PaymentService;
use Modules\Payments\Support\PaymentResult;

require_once __DIR__.'/PaymentsTestCase.php';

/** Option payments.fees: the fee the gateway keeps is recorded on the payment and posted from the bearer's side. */
final class GatewayFeeTest extends PaymentsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['project.vat_rate' => '15', 'payments.split' => 'on']);
    }

    private function service(): PaymentService
    {
        return app(PaymentService::class);
    }

    private static function sar(int $minor): Money
    {
        return Money::ofMinor($minor, 'SAR');
    }

    private function balance(string $type, ?PaymentDestination $owner = null): int
    {
        return app(Ledger::class)->balance($owner ?? new Platform, $type, 'SAR')->minor;
    }

    private function destination(string $destination): PaymentDestination
    {
        return PaymentDestination::query()->where(['driver' => 'stub', 'destination' => $destination])->firstOrFail();
    }

    /** @param array<string, int> $shares */
    private function pay(int $amount, string $reference, array $shares, ?int $fee): Payment
    {
        $split   = array_map(fn ($d, $m) => ['destination' => (string) $d, 'amount' => self::sar($m)], array_keys($shares), array_values($shares));
        $payment = $this->service()->create(self::sar($amount), $reference, $this->user, null, [], $shares === [] ? null : $split);

        return $this->service()->apply($payment, new PaymentResult(PaymentStatus::Paid, null, null, null, [], null, $fee));
    }

    private function verify(): void
    {
        $this->artisan('ledger:verify')->assertExitCode(0);
    }

    public function test_by_default_the_platform_bears_the_fee(): void
    {
        $payment = $this->pay(10000, 'fee-1', ['dest_A' => 3333, 'dest_B' => 5000], 290);

        $this->assertSame(290, $payment->gateway_fee);
        $this->assertSame('platform', $payment->gateway_fee_bearer);
        $this->assertSame(290, $this->balance(AccountType::GATEWAY_FEES));
        $this->assertSame(10000 - 290, $this->balance(AccountType::RECEIVABLE)); // the gateway pays us the rest
        $this->assertSame(3333, $this->balance(AccountType::EARNINGS, $this->destination('dest_A'))); // untouched
        $this->assertSame(0, $this->balance(AccountType::GATEWAY_FEES, $this->destination('dest_A')));
        $this->verify();
    }

    public function test_with_provider_the_fee_is_shared_by_the_parts_largest_remainder_first(): void
    {
        config(['payments.fees' => 'provider']);

        // 100.00: A 33.33, B 50.00, platform 16.67; fee 2.90 = 290 shared over 3333 : 5000.
        $payment = $this->pay(10000, 'fee-2', ['dest_A' => 3333, 'dest_B' => 5000], 290);

        $this->assertSame('provider', $payment->gateway_fee_bearer);
        $a = $this->balance(AccountType::GATEWAY_FEES, $this->destination('dest_A'));
        $b = $this->balance(AccountType::GATEWAY_FEES, $this->destination('dest_B'));

        $this->assertSame(290, $a + $b);
        $this->assertSame([116, 174], [$a, $b]); // 290 x 3333 / 8333 = 115.99, 290 x 5000 / 8333 = 174.01: 115 + 174 + the leftover unit to A
        $this->assertSame(0, $this->balance(AccountType::GATEWAY_FEES));
        $this->assertSame(10000 - 290, $this->balance(AccountType::RECEIVABLE));
        $this->verify();
    }

    public function test_provider_with_no_split_falls_back_to_the_platform(): void
    {
        config(['payments.fees' => 'provider', 'payments.split' => 'off']);

        $payment = $this->pay(5000, 'fee-3', [], 150);

        $this->assertSame('platform', $payment->gateway_fee_bearer);
        $this->assertSame(150, $this->balance(AccountType::GATEWAY_FEES));
    }

    public function test_no_reported_fee_posts_nothing_and_a_replay_posts_once(): void
    {
        $payment = $this->pay(5000, 'fee-4', ['dest_A' => 1000], null);

        $this->assertNull($payment->gateway_fee);
        $this->assertSame(0, LedgerEntry::query()->where('idempotency_key', 'like', '%:fee')->count());

        $paid = $this->pay(5000, 'fee-5', ['dest_A' => 1000], 100);
        $this->service()->apply($paid, new PaymentResult(PaymentStatus::Paid, null, null, null, [], null, 100));

        $this->assertSame(1, LedgerEntry::query()->where('idempotency_key', 'payment:fee-5:fee')->count());
    }

    public function test_changing_the_option_later_does_not_restate_a_past_payment(): void
    {
        $payment = $this->pay(10000, 'fee-6', ['dest_A' => 5000], 200);
        config(['payments.fees' => 'provider']);

        $this->assertSame('platform', $payment->refresh()->gateway_fee_bearer);
        $this->assertSame(200, $this->balance(AccountType::GATEWAY_FEES));
    }

    public function test_a_refund_posts_back_the_part_of_the_fee_the_gateway_returned_to_the_same_bearer(): void
    {
        config(['payments.fees' => 'provider']);
        $payment = $this->pay(10000, 'fee-7', ['dest_A' => 3000, 'dest_B' => 3000], 300); // 150 each

        $this->service()->refund($payment, 'rf-7a', self::sar(4000)); // the stub returns 300 x 4000 / 10000 = 120
        $this->service()->refund($payment, 'rf-7b', self::sar(6000)); // and the other 180: 300 in all

        $this->assertSame(0, $this->balance(AccountType::GATEWAY_FEES, $this->destination('dest_A')));
        $this->assertSame(0, $this->balance(AccountType::GATEWAY_FEES, $this->destination('dest_B')));
        $this->assertSame(0, $this->balance(AccountType::GATEWAY_FEES));
        $this->verify();
    }

    public function test_a_gateway_that_keeps_its_fee_on_refund_posts_nothing_back(): void
    {
        $payment = $this->pay(10000, 'fee-8', ['dest_A' => 3000], 250);
        $payment->forceFill(['meta' => ['stub_fee_refund' => 'none']])->save();

        $this->service()->refund($payment, 'rf-8', self::sar(10000));

        $this->assertSame(250, $this->balance(AccountType::GATEWAY_FEES));
        $this->assertSame(0, LedgerEntry::query()->where('idempotency_key', 'like', 'refund:rf-8:fee')->count());
        $this->verify();
    }

    public function test_the_stub_reports_a_fake_fee_when_it_is_asked_for_the_status(): void
    {
        config(['payments.stub_fee_percent' => '2.5']);
        $payment = $this->makePayment('stub', 'gw_fee', 10000, 'SAR', 'pending', 'fee-9');
        $payment->forceFill(['meta' => ['stub_status' => 'paid']])->save();

        $this->service()->refresh($payment);

        $this->assertSame(250, $payment->refresh()->gateway_fee); // 2.5% of 100.00
        $this->assertSame(250, $this->balance(AccountType::GATEWAY_FEES));
    }

    public function test_an_unknown_value_stops_the_app_at_boot(): void
    {
        config(['payments.fees' => 'customer']);

        $this->assertNotEmpty(GatewayManager::configErrors());
        $this->assertStringContainsString('PAYMENTS_FEES', implode(' ', GatewayManager::configErrors()));
        $this->assertInstanceOf(PaymentsMisconfigured::class, new PaymentsMisconfigured(GatewayManager::configErrors()));
    }
}

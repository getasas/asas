<?php

declare(strict_types=1);

namespace Modules\Payments\Tests;

use App\Support\Money;
use Modules\Ledger\AccountType;
use Modules\Ledger\Exceptions\IdempotencyConflict;
use Modules\Ledger\Ledger;
use Modules\Ledger\Line;
use Modules\Ledger\Models\LedgerAccount;
use Modules\Ledger\Models\LedgerEntry;
use Modules\Ledger\Platform;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Enums\RefundStatus;
use Modules\Payments\Models\Payment;
use Modules\Payments\Models\PaymentDestination;
use Modules\Payments\Models\PaymentRefund;
use Modules\Payments\Services\PaymentLedger;
use Modules\Payments\Services\PaymentService;
use Modules\Payments\Support\PaymentResult;

require_once __DIR__.'/PaymentsTestCase.php';

/** Every money movement of a payment is posted to the ledger, in the same transaction, once. */
final class PaymentLedgerTest extends PaymentsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['project.vat_rate' => '15']);
    }

    private function service(): PaymentService
    {
        return app(PaymentService::class);
    }

    private static function sar(int $minor): Money
    {
        return Money::ofMinor($minor, 'SAR');
    }

    /** @param array<string, int> $shares destination => minor units */
    private function split(array $shares): array
    {
        return array_map(fn ($destination, $minor) => ['destination' => (string) $destination, 'amount' => self::sar($minor)], array_keys($shares), array_values($shares));
    }

    private function pay(int $amount, string $reference, ?array $split = null): Payment
    {
        $payment = $this->service()->create(self::sar($amount), $reference, $this->user, null, [], $split);

        return $this->service()->apply($payment, new PaymentResult(PaymentStatus::Paid));
    }

    private function balance(string $type, ?PaymentDestination $owner = null): int
    {
        return app(Ledger::class)->balance($owner ?? new Platform, $type, 'SAR')->minor;
    }

    private function destination(string $destination): PaymentDestination
    {
        return PaymentDestination::query()->where(['driver' => 'stub', 'destination' => $destination])->firstOrFail();
    }

    /** @return list<string> */
    private function keys(string $prefix = ''): array
    {
        return LedgerEntry::query()->where('idempotency_key', 'like', $prefix.'%')->orderBy('id')->pluck('idempotency_key')->all();
    }

    private function verify(): void
    {
        $this->artisan('ledger:verify')->assertExitCode(0);
    }

    public function test_a_paid_payment_without_a_split_is_a_sale_of_the_platform(): void
    {
        $this->pay(11500, 'order-1');

        $this->assertSame(['payment:order-1:paid'], $this->keys());
        $this->assertSame(11500, $this->balance(AccountType::RECEIVABLE));
        $this->assertSame(11500, $this->balance('sales'));
        $this->assertSame(0, $this->balance(AccountType::COMMISSION));
        $this->verify();
    }

    public function test_a_replayed_webhook_and_a_second_apply_post_nothing(): void
    {
        $payment = $this->makePayment('stub', 'gw_hook', 5000, 'SAR', 'pending', 'order-hook');
        $body    = json_encode(['id' => 'e1', 'payment' => 'gw_hook', 'status' => 'paid']);
        $headers = ['x-stub-signature' => hash_hmac('sha256', $body, (string) config('app.key'))];

        $this->webhook('stub', $body, $headers)->assertOk();
        $this->webhook('stub', $body, $headers)->assertOk();
        $this->service()->apply($payment, new PaymentResult(PaymentStatus::Paid));

        $this->assertSame(['payment:order-hook:paid'], $this->keys());

        // The ledger itself is the last line: posting again for the same payment returns the first entry.
        $entries = LedgerEntry::query()->count();
        app(PaymentLedger::class)->paid($payment->refresh());
        $this->assertSame($entries, LedgerEntry::query()->count());
        $this->verify();
    }

    public function test_a_captured_payment_posts_once_and_a_voided_one_posts_nothing(): void
    {
        config(['payments.capture' => 'manual']);

        $authorized = $this->makePayment('stub', 'gw_auth', 5000, 'SAR', 'authorized', 'order-auth');
        $this->assertSame([], $this->keys());

        $this->service()->capture($authorized);
        $this->service()->capture($authorized);
        $this->assertSame(['payment:order-auth:paid'], $this->keys());

        $voided = $this->makePayment('stub', 'gw_void', 7000, 'SAR', 'authorized', 'order-void');
        $this->service()->void($voided);

        $this->assertSame(PaymentStatus::Voided, $voided->refresh()->status);
        $this->assertSame(['payment:order-auth:paid'], $this->keys());
        $this->assertSame(5000, $this->balance(AccountType::RECEIVABLE));
    }

    public function test_a_failed_posting_rolls_the_payment_back_so_the_gateway_delivers_again(): void
    {
        // Same key, other content: the ledger refuses it.
        app(Ledger::class)->post('payment:order-bad:paid', 'other', [Line::debit(new Platform, AccountType::RECEIVABLE, self::sar(1)), Line::credit(new Platform, AccountType::COMMISSION, self::sar(1))]);

        $payment = $this->service()->create(self::sar(5000), 'order-bad', $this->user);

        try {
            $this->service()->apply($payment, new PaymentResult(PaymentStatus::Paid));
            $this->fail('IdempotencyConflict expected');
        } catch (IdempotencyConflict) {
            // expected
        }

        $payment->refresh();
        $this->assertSame(PaymentStatus::Pending, $payment->status);
        $this->assertNull($payment->paid_at);
    }

    public function test_a_split_payment_posts_each_destination_and_the_commission_with_its_vat(): void
    {
        config(['payments.split' => 'on']);

        // 100.00: A 33.33, B 50.00, the platform's part 16.67 is commission plus 15% VAT on it (gross: net 14.50, VAT 2.17).
        $payment = $this->pay(10000, 'order-split', $this->split(['dest_A' => 3333, 'dest_B' => 5000]));

        $this->assertSame([
            'payment:order-split:paid:to:dest_A',
            'payment:order-split:paid:to:dest_B',
            'payment:order-split:paid:platform',
        ], $this->keys());

        $this->assertSame(3333, $this->balance(AccountType::EARNINGS, $this->destination('dest_A')));
        $this->assertSame(5000, $this->balance(AccountType::EARNINGS, $this->destination('dest_B')));
        $this->assertSame(1450, $this->balance(AccountType::COMMISSION));
        $this->assertSame(217, $this->balance(AccountType::VAT_PAYABLE));
        $this->assertSame(10000, $this->balance(AccountType::RECEIVABLE));
        $this->assertSame(0, $this->balance('sales'));

        $entry = LedgerEntry::query()->where('idempotency_key', 'payment:order-split:paid:platform')->firstOrFail();
        $this->assertSame('15', $entry->vat_rate);
        $this->assertSame('rate_part_half_up', $entry->rule);
        $this->assertSame($payment->getKey(), $entry->meta['payment_id']);

        $this->assertSame('payment_destination', LedgerAccount::query()->where('type', AccountType::EARNINGS)->value('owner_type'));
        $this->verify();
    }

    public function test_a_destination_can_be_linked_to_the_projects_seller_later_without_reposting(): void
    {
        config(['payments.split' => 'on']);
        $this->pay(10000, 'order-link', $this->split(['dest_A' => 4000]));
        $entries = LedgerEntry::query()->count();

        $this->destination('dest_A')->linkTo($this->user);

        $this->assertSame($this->user->getKey(), $this->destination('dest_A')->owner->getKey());
        $this->assertSame(4000, $this->balance(AccountType::EARNINGS, $this->destination('dest_A')));
        $this->assertSame($entries, LedgerEntry::query()->count());
    }

    public function test_a_split_with_no_vat_rate_posts_the_whole_rest_as_commission(): void
    {
        config(['payments.split' => 'on', 'project.vat_rate' => '0']);

        $this->pay(10000, 'order-novat', $this->split(['dest_A' => 8000]));

        $this->assertSame(2000, $this->balance(AccountType::COMMISSION));
        $this->assertSame(0, $this->balance(AccountType::VAT_PAYABLE));
    }

    public function test_a_split_payment_that_is_all_the_platforms_is_a_sale_and_one_that_is_all_sellers_has_no_commission(): void
    {
        config(['payments.split' => 'on']);

        $this->pay(5000, 'order-own', []);
        $this->assertSame(5000, $this->balance('sales'));

        $this->pay(6000, 'order-all', $this->split(['dest_A' => 6000]));
        $this->assertSame(0, $this->balance(AccountType::COMMISSION));
        $this->assertSame(['payment:order-own:paid', 'payment:order-all:paid:to:dest_A'], $this->keys());
    }

    public function test_a_refund_without_a_split_gives_back_the_sale(): void
    {
        $payment = $this->pay(5000, 'order-r1');

        $refund = $this->service()->refund($payment, 'rf-1', self::sar(2000));
        $this->service()->refund($payment, 'rf-1'); // the same reference again: nothing new

        $this->assertSame(RefundStatus::Succeeded, $refund->status);
        $this->assertSame(['payment:order-r1:paid', 'refund:rf-1', 'refund:rf-1:platform'], $this->keys());
        $this->assertSame(3000, $this->balance(AccountType::RECEIVABLE));
        $this->assertSame(3000, $this->balance('sales'));
        $this->assertSame(0, $this->balance(AccountType::REFUNDS));
        $this->assertSame('payment.sale_refund', LedgerEntry::query()->where('idempotency_key', 'refund:rf-1:platform')->value('kind')); // not commission

        $entries = LedgerEntry::query()->count();
        app(PaymentLedger::class)->refunded($payment->refresh(), $refund); // a replay posts nothing
        $this->assertSame($entries, LedgerEntry::query()->count());
        $this->verify();
    }

    public function test_a_split_refund_reverses_each_part_pro_rata_and_the_vat_on_the_commission(): void
    {
        config(['payments.split' => 'on']);
        $payment = $this->pay(10000, 'order-r2', $this->split(['dest_A' => 3333, 'dest_B' => 5000]));

        // 30.00 back: A 9.99, B 15.00, the platform's part 5.01 (commission 4.36 and VAT 0.65).
        $this->service()->refund($payment, 'rf-2', self::sar(3000));

        $this->assertSame(['refund:rf-2', 'refund:rf-2:to:dest_A', 'refund:rf-2:to:dest_B', 'refund:rf-2:platform'], $this->keys('refund:'));
        // The gateway takes each destination's share back from the destination: its earnings go down, it owes nothing.
        $this->assertSame(3333 - 999, $this->balance(AccountType::EARNINGS, $this->destination('dest_A')));
        $this->assertSame(5000 - 1500, $this->balance(AccountType::EARNINGS, $this->destination('dest_B')));
        $this->assertSame(0, $this->balance(AccountType::PROVIDER_OWES, $this->destination('dest_A')));
        $this->assertSame(0, $this->balance(AccountType::PROVIDER_OWES, $this->destination('dest_B')));
        $this->assertSame(1450 - 436, $this->balance(AccountType::COMMISSION));
        $this->assertSame(217 - 65, $this->balance(AccountType::VAT_PAYABLE));
        $this->assertSame(7000, $this->balance(AccountType::RECEIVABLE));
        $this->assertSame(0, $this->balance(AccountType::REFUNDS));
        $this->assertSame('15', LedgerEntry::query()->where('idempotency_key', 'refund:rf-2:platform')->value('vat_rate'));
        $this->verify();
    }

    public function test_partial_refunds_of_the_platforms_part_add_back_to_exactly_its_commission_and_vat(): void
    {
        config(['payments.split' => 'on']);
        $payment = $this->pay(10000, 'order-resid', $this->split(['dest_A' => 9900])); // the platform's part is 1.00: commission 0.87, VAT 0.13

        $this->assertSame(87, $this->balance(AccountType::COMMISSION));
        $this->assertSame(13, $this->balance(AccountType::VAT_PAYABLE));

        $this->service()->refund($payment, 'rf-r1', self::sar(5000));
        $this->service()->refund($payment, 'rf-r2', self::sar(5000));

        $this->assertSame(0, $this->balance(AccountType::COMMISSION));
        $this->assertSame(0, $this->balance(AccountType::VAT_PAYABLE));
        $this->assertSame(0, $this->balance(AccountType::REFUNDS));
        $this->verify();
    }

    public function test_three_uneven_refunds_leave_no_commission_or_vat_residue(): void
    {
        config(['payments.split' => 'on']);
        $payment = $this->pay(10000, 'order-resid3', $this->split(['dest_A' => 9900]));

        foreach (['rf-s1' => 3300, 'rf-s2' => 3300, 'rf-s3' => 3400] as $reference => $minor) {
            $this->service()->refund($payment, $reference, self::sar($minor));
        }

        $this->assertSame(0, $this->balance(AccountType::COMMISSION));
        $this->assertSame(0, $this->balance(AccountType::VAT_PAYABLE));
        $this->assertSame(0, $this->balance(AccountType::RECEIVABLE));
        $this->assertSame(0, $this->balance(AccountType::REFUNDS));
        $this->verify();
    }

    public function test_an_older_refund_settled_by_hand_after_a_newer_one_leaves_no_residue(): void
    {
        config(['payments.split' => 'on']);
        $payment = $this->pay(10000, 'order-late', $this->split(['dest_A' => 9900]));
        $payment->forceFill(['meta' => ['stub_refund' => 'timeout']])->save();

        $older = $this->service()->refund($payment, 'rf-late-1', self::sar(5000));
        $this->assertSame(RefundStatus::Pending, $older->status);

        // refund() refuses while another is pending, so the odd order is forced on the rows: the older one is out of the way
        // while the newer is asked, then back in doubt when it is settled by hand.
        $payment->refresh()->forceFill(['meta' => null])->save();
        $older->forceFill(['status' => RefundStatus::Failed])->save();
        $newer = $this->service()->refund($payment->refresh(), 'rf-late-2', self::sar(5000));
        $this->assertSame(RefundStatus::Succeeded, $newer->status);

        $older->forceFill(['status' => RefundStatus::Pending])->save();
        $this->service()->settleRefundByHand($older, RefundStatus::Succeeded);

        $this->assertSame(0, $this->balance(AccountType::COMMISSION));
        $this->assertSame(0, $this->balance(AccountType::VAT_PAYABLE));
        $this->assertSame(0, $this->balance(AccountType::REFUNDS));
        $this->verify();
    }

    public function test_a_refund_keeps_the_vat_rate_the_payment_was_posted_with(): void
    {
        config(['payments.split' => 'on']);
        $payment = $this->pay(10000, 'order-rate', $this->split(['dest_A' => 5000]));
        config(['project.vat_rate' => '5']); // a later change never re-states past records

        $this->service()->refund($payment, 'rf-rate', self::sar(10000));

        $this->assertSame('15', LedgerEntry::query()->where('idempotency_key', 'refund:rf-rate:platform')->value('vat_rate'));
        $this->assertSame(0, $this->balance(AccountType::COMMISSION));
        $this->assertSame(0, $this->balance(AccountType::VAT_PAYABLE));
    }

    public function test_a_dashboard_refund_on_a_split_payment_posts_only_what_is_known(): void
    {
        config(['payments.split' => 'on']);
        $payment = $this->pay(10000, 'order-dash', $this->split(['dest_A' => 3333, 'dest_B' => 5000]));
        $payment->forceFill(['meta' => ['stub_refunded' => 3000]])->save();

        $this->service()->refresh($payment);
        $this->service()->refresh($payment); // the gateway keeps reporting the same total: nothing more

        $refund = PaymentRefund::query()->where('payment_id', $payment->getKey())->sole();
        $this->assertSame(PaymentRefund::SOURCE_GATEWAY, $refund->source);
        $this->assertSame(['refund:'.$refund->reference], $this->keys('refund:'));
        $this->assertTrue((bool) LedgerEntry::query()->where('idempotency_key', 'refund:'.$refund->reference)->firstOrFail()->meta['split_unknown']);
        $this->assertSame(3000, $this->balance(AccountType::REFUNDS)); // open until the split is posted by hand
        $this->assertSame(7000, $this->balance(AccountType::RECEIVABLE));
        $this->assertSame(0, $this->balance(AccountType::PROVIDER_OWES, $this->destination('dest_A')));
        $this->assertTrue($payment->refresh()->meta['split_refund_unknown']);
        $this->verify();
    }

    public function test_a_dashboard_refund_on_a_payment_without_a_split_is_fully_posted(): void
    {
        $payment = $this->pay(5000, 'order-dash2');
        $payment->forceFill(['meta' => ['stub_refunded' => 5000]])->save();

        $this->service()->refresh($payment);

        $this->assertSame(0, $this->balance(AccountType::RECEIVABLE));
        $this->assertSame(0, $this->balance('sales'));
        $this->assertSame(0, $this->balance(AccountType::REFUNDS));
    }

    public function test_a_refund_settled_by_hand_posts_when_it_succeeds_and_nothing_when_it_fails(): void
    {
        $payment = $this->pay(5000, 'order-hand');
        $payment->forceFill(['meta' => ['stub_refund' => 'timeout']])->save();

        $inDoubt = $this->service()->refund($payment, 'rf-doubt', self::sar(1000));
        $this->assertSame(RefundStatus::Pending, $inDoubt->status);
        $this->assertSame(['payment:order-hand:paid'], $this->keys());

        $this->service()->settleRefundByHand($inDoubt, RefundStatus::Failed);
        $this->assertSame(['payment:order-hand:paid'], $this->keys());

        $payment->forceFill(['meta' => ['stub_refund' => 'timeout']])->save();
        $second = $this->service()->refund($payment->refresh(), 'rf-doubt-2', self::sar(1000));
        $this->service()->settleRefundByHand($second, RefundStatus::Succeeded);
        $this->service()->settleRefundByHand($second, RefundStatus::Succeeded); // settled once

        $this->assertSame(['payment:order-hand:paid', 'refund:rf-doubt-2', 'refund:rf-doubt-2:platform'], $this->keys());
        $this->assertSame(4000, $this->balance(AccountType::RECEIVABLE));
        $this->verify();
    }

    public function test_a_refused_refund_posts_nothing(): void
    {
        $payment = $this->pay(5000, 'order-refused');
        $payment->forceFill(['meta' => ['stub_refund' => 'refused']])->save();

        try {
            $this->service()->refund($payment, 'rf-refused', self::sar(1000));
        } catch (\Throwable) {
            // the gateway refused
        }

        $this->assertSame(['payment:order-refused:paid'], $this->keys());
    }

    public function test_a_long_reference_still_gives_a_valid_key(): void
    {
        $reference = str_repeat('r', 180);
        $this->pay(5000, $reference);

        $key = LedgerEntry::query()->value('idempotency_key');
        $this->assertLessThanOrEqual(191, strlen($key));
        $this->pay(5000, $reference); // replay: same key, no second entry
        $this->assertSame(1, LedgerEntry::query()->count());
    }
}

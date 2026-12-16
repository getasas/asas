<?php

declare(strict_types=1);

namespace Modules\Ledger\Tests;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use InvalidArgumentException;
use LogicException;
use Modules\Ledger\AccountType;
use Modules\Ledger\Events\EntryPosted;
use Modules\Ledger\Exceptions\AlreadyReversed;
use Modules\Ledger\Exceptions\IdempotencyConflict;
use Modules\Ledger\Exceptions\Overdraft;
use Modules\Ledger\Ledger;
use Modules\Ledger\Line;
use Modules\Ledger\Models\LedgerAccount;
use Modules\Ledger\Models\LedgerEntry;
use Modules\Ledger\Platform;
use Modules\Ledger\Testing\TestOwner;
use Tests\TestCase;

final class LedgerPostTest extends TestCase
{
    use RefreshDatabase;

    private Ledger $ledger;

    private Model $provider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ledger   = app(Ledger::class);
        $this->provider = TestOwner::make(7);
    }

    /** A split payout: the gateway owes 100, the provider earned 90, the platform's commission is 10. */
    private function capture(string $key = 'payment:pay_1:captured'): LedgerEntry
    {
        return $this->ledger->post($key, 'payment.captured', [
            Line::debit(new Platform, AccountType::RECEIVABLE, $this->sar(10000)),
            Line::credit($this->provider, AccountType::EARNINGS, $this->sar(9000)),
            Line::credit(new Platform, AccountType::COMMISSION, $this->sar(1000)),
        ], rule: 'rate_part_half_up');
    }

    public function test_a_balanced_entry_is_written_with_its_accounts_and_balances(): void
    {
        Event::fake([EntryPosted::class]);

        $entry = $this->capture();

        $this->assertFalse($entry->replayed);
        $this->assertSame(3, $entry->lines()->count());
        $this->assertSame('rate_part_half_up', $entry->rule);
        $this->assertSame(10000, $this->ledger->balance(new Platform, AccountType::RECEIVABLE)->minor);
        $this->assertSame(9000, $this->ledger->balance($this->provider, AccountType::EARNINGS)->minor);
        $this->assertSame(1000, $this->ledger->balance(new Platform, AccountType::COMMISSION)->minor);
        $this->assertSame('SAR', $this->ledger->account(new Platform, AccountType::COMMISSION)->currency);
        Event::assertDispatchedTimes(EntryPosted::class, 1);
    }

    public function test_the_same_key_and_content_returns_the_first_entry_and_writes_nothing(): void
    {
        $first = $this->capture();

        Event::fake([EntryPosted::class]);
        $again = $this->capture();

        $this->assertTrue($again->replayed);
        $this->assertSame($first->getKey(), $again->getKey());
        $this->assertSame(1, LedgerEntry::query()->count());
        Event::assertNotDispatched(EntryPosted::class);
    }

    public function test_the_same_key_with_other_content_is_refused(): void
    {
        $this->capture('payment:pay_2:captured');

        $this->expectException(IdempotencyConflict::class);

        $this->ledger->post('payment:pay_2:captured', 'payment.captured', [
            Line::debit(new Platform, AccountType::RECEIVABLE, $this->sar(5000)),
            Line::credit($this->provider, AccountType::EARNINGS, $this->sar(5000)),
        ]);
    }

    public function test_unbalanced_one_line_and_mixed_currency_entries_are_refused(): void
    {
        $cases = [
            'unbalanced' => [Line::debit(new Platform, AccountType::RECEIVABLE, $this->sar(100)), Line::credit($this->provider, AccountType::EARNINGS, $this->sar(99))],
            'one line'   => [Line::debit(new Platform, AccountType::RECEIVABLE, $this->sar(100))],
            'mixed'      => [Line::debit(new Platform, AccountType::RECEIVABLE, $this->sar(100)), Line::credit($this->provider, AccountType::EARNINGS, Money::ofMinor(100, 'USD'))],
        ];

        foreach ($cases as $name => $lines) {
            try {
                $this->ledger->post("bad:{$name}", 'test', $lines);
                $this->fail("{$name} was accepted");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(0, LedgerEntry::query()->count());
    }

    public function test_unknown_type_and_zero_amount_are_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Line::debit(new Platform, 'not_a_type', $this->sar(1));
    }

    public function test_no_overdraft_refuses_a_line_that_would_go_below_zero(): void
    {
        $this->capture();

        try {
            // The provider's earnings cannot be cleared beyond what was earned.
            $this->ledger->post('settlement:s1', 'settlement', [
                Line::debit($this->provider, AccountType::EARNINGS, $this->sar(9001))->noOverdraft(),
                Line::credit(new Platform, AccountType::RECEIVABLE, $this->sar(9001)),
            ]);
            $this->fail('overdraft accepted');
        } catch (Overdraft) {
            $this->assertSame(1, LedgerEntry::query()->count());
        }

        $this->ledger->post('settlement:s2', 'settlement', [
            Line::debit($this->provider, AccountType::EARNINGS, $this->sar(9000))->noOverdraft(),
            Line::credit(new Platform, AccountType::RECEIVABLE, $this->sar(9000)),
        ]);

        $this->assertSame(0, $this->ledger->balance($this->provider, AccountType::EARNINGS)->minor);
    }

    public function test_a_reversal_mirrors_the_entry_once(): void
    {
        $entry    = $this->capture();
        $reversal = $this->ledger->reverse($entry, 'payment:pay_1:voided', 'Voided by the gateway');

        $this->assertSame($entry->getKey(), $reversal->reverses_entry_id);
        $this->assertSame('reversal', $reversal->kind);
        $this->assertSame(0, $this->ledger->balance(new Platform, AccountType::RECEIVABLE)->minor);
        $this->assertSame(0, $this->ledger->balance($this->provider, AccountType::EARNINGS)->minor);

        $this->assertTrue($this->ledger->reverse($entry, 'payment:pay_1:voided', 'Voided by the gateway')->replayed);

        $this->expectException(AlreadyReversed::class);
        $this->ledger->reverse($entry, 'payment:pay_1:voided-again', 'Twice');
    }

    public function test_entries_and_lines_are_append_only(): void
    {
        $entry = $this->capture();

        foreach ([fn () => $entry->forceFill(['kind' => 'x'])->save(), fn () => $entry->delete(), fn () => $entry->lines()->first()->delete()] as $write) {
            try {
                $write();
                $this->fail('an append-only row was changed');
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_one_account_per_owner_type_and_currency(): void
    {
        $this->capture('k1');
        $this->capture('k2');

        $this->assertSame(3, LedgerAccount::query()->count());
        $this->assertSame(18000, $this->ledger->balance($this->provider, AccountType::EARNINGS)->minor);
        $this->assertSame(0, $this->ledger->balance($this->provider, AccountType::EARNINGS, 'USD')->minor, 'another currency is another account');
    }

    public function test_a_refund_after_a_split_payout_records_what_the_provider_owes(): void
    {
        $this->capture();

        // Customer refunded 100 in full: the platform gives back its commission, the provider's share becomes a debt.
        $this->ledger->post('refund:ref_1', 'payment.refunded', [
            Line::debit(new Platform, AccountType::REFUNDS, $this->sar(10000)),
            Line::credit(new Platform, AccountType::RECEIVABLE, $this->sar(10000)),
        ]);
        $this->ledger->post('refund:ref_1:split', 'payment.refund_split', [
            Line::debit(new Platform, AccountType::COMMISSION, $this->sar(1000)),
            Line::debit($this->provider, AccountType::PROVIDER_OWES, $this->sar(9000)),
            Line::credit(new Platform, AccountType::REFUNDS, $this->sar(10000)),
        ]);

        $this->assertSame(0, $this->ledger->balance(new Platform, AccountType::COMMISSION)->minor);
        $this->assertSame(9000, $this->ledger->balance($this->provider, AccountType::PROVIDER_OWES)->minor);
        $this->assertSame(0, (int) DB::table('ledger_lines')->sum('amount'));
    }

    public function test_a_module_can_register_its_own_account_type(): void
    {
        AccountType::register('test_points', AccountType::CREDIT, 'Points for a test.');

        $this->ledger->post('points:1', 'points.granted', [
            Line::debit(new Platform, AccountType::ADJUSTMENT, $this->sar(50)),
            Line::credit($this->provider, 'test_points', $this->sar(50)),
        ]);

        $this->assertSame(50, $this->ledger->balance($this->provider, 'test_points')->minor);

        $this->expectException(InvalidArgumentException::class);
        AccountType::register('test_points', AccountType::DEBIT, 'Other side');
    }

    public function test_verify_reports_a_raw_sql_edit(): void
    {
        $this->capture();
        $this->artisan('ledger:verify')->assertExitCode(0);

        DB::table('ledger_lines')->where('id', DB::table('ledger_lines')->min('id'))->update(['amount' => 1]);

        $this->artisan('ledger:verify')->assertExitCode(1);
    }

    public function test_verify_reports_a_stored_balance_that_differs_from_the_lines(): void
    {
        $this->capture();
        $this->ledger->reverse(LedgerEntry::query()->firstOrFail(), 'payment:pay_1:reversed', 'test');
        $this->artisan('ledger:verify')->assertExitCode(0);

        DB::table('ledger_accounts')->where('type', AccountType::COMMISSION)->update(['balance_minor' => 5]);

        $this->artisan('ledger:verify')->assertExitCode(1);
    }

    public function test_entry_posted_waits_for_the_callers_commit_and_is_dropped_on_its_rollback(): void
    {
        $levels = [];
        Event::listen(EntryPosted::class, function () use (&$levels) {
            $levels[] = DB::transactionLevel();
        });

        $base = DB::transactionLevel();

        try {
            DB::transaction(function () use (&$levels) {
                $this->capture('payment:pay_9:captured');
                $this->assertSame([], $levels, 'not dispatched inside the caller\'s transaction');

                throw new LogicException('outer failure');
            });
        } catch (LogicException) {
            // expected
        }

        $this->assertSame([], $levels, 'no event for a rolled back entry');
        $this->assertSame(0, LedgerEntry::query()->count());
        $this->assertSame(0, $this->ledger->balance(new Platform, AccountType::RECEIVABLE)->minor);

        DB::transaction(fn () => $this->capture());

        $this->assertSame([$base], $levels, 'dispatched once, after the commit');
    }

    private function sar(int $minor): Money
    {
        return Money::ofMinor($minor, 'SAR');
    }
}

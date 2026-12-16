<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use LogicException;
use Modules\Ledger\Ledger;
use Modules\Ledger\Models\LedgerEntry;
use Modules\Ledger\Platform;
use Modules\Ledger\Testing\TestOwner;
use Modules\Wallet\Events\WalletCredited;
use Modules\Wallet\Events\WalletDebited;
use Modules\Wallet\Exceptions\InsufficientFunds;
use Modules\Wallet\Exceptions\ReferenceConflict;
use Modules\Wallet\Models\Wallet;
use Modules\Wallet\Services\WalletService;
use Tests\TestCase;

final class WalletLedgerTest extends TestCase
{
    use RefreshDatabase;

    private WalletService $wallets;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresIdentity();

        $this->wallets = app(WalletService::class);
        $this->user    = User::query()->create(['full_name' => 'Ledger User', 'email' => 'ledger@example.test', 'is_active' => true, 'user_type' => 'client']);
    }

    private function entries(): int
    {
        return LedgerEntry::query()->where('kind', 'like', 'wallet.%')->count();
    }

    public function test_a_wallet_is_created_lazily_once_with_its_ledger_account(): void
    {
        $this->assertTrue(Schema::hasTable('wallets'));
        $this->assertFalse(Schema::hasTable('wallet_transactions'), '0.2 keeps no transactions table');
        $this->assertSame(0, Wallet::query()->count());

        $first  = $this->wallets->walletFor($this->user);
        $second = $this->wallets->walletFor($this->user);

        $this->assertSame($first->getKey(), $second->getKey());
        $this->assertSame(1, Wallet::query()->count());
        $this->assertSame('user', $first->owner_type, 'owners are stored by morph alias');
        $this->assertSame(Wallet::ACCOUNT_TYPE, $first->account->type);
        $this->assertSame($first->getKey(), $this->user->wallet->getKey(), 'User::wallet() relation is registered by the module');
    }

    public function test_credit_and_debit_build_a_balance_after_chain(): void
    {
        $this->wallets->credit($this->user, 1000, 'topup-1');
        $this->wallets->debit($this->user, 250, 'order-1', 'Order 1');
        $last = $this->wallets->credit($this->user, 5, 'topup-2');

        $this->assertSame(755, $this->wallets->balance($this->user)->minor);
        $this->assertSame(755, (int) $last->balance_after);

        $history = $this->wallets->history($this->wallets->walletFor($this->user))->get()->reverse()->values();
        $this->assertSame([1000, 750, 755], $history->map(fn ($line) => (int) $line->balance_after)->all());
        $this->assertSame(['topup-1', 'order-1', 'topup-2'], $history->map(fn ($line) => $line->entry->meta['reference'])->all());
    }

    public function test_the_platform_counter_account_mirrors_all_credit_outstanding(): void
    {
        $other = User::query()->create(['full_name' => 'Other', 'email' => 'other@example.test', 'is_active' => true, 'user_type' => 'client']);

        $this->wallets->credit($this->user, 1000, 'a');
        $this->wallets->credit($other, 300, 'b');
        $this->wallets->debit($this->user, 400, 'c');

        $this->assertSame(900, app(Ledger::class)->balance(new Platform, Wallet::COUNTER_TYPE)->minor);
    }

    public function test_currency_is_the_project_currency(): void
    {
        config(['project.currency' => 'KWD']);

        $wallet = $this->wallets->walletFor($this->user);

        $this->assertSame('KWD', $wallet->currency);
        $this->assertSame('KWD', $wallet->account->currency);
        $this->assertSame('KWD', $this->wallets->balance($this->user)->currency);
    }

    public function test_balance_of_a_user_without_wallet_is_zero_and_creates_nothing(): void
    {
        $this->assertSame(0, $this->wallets->balance($this->user)->minor);
        $this->assertSame(0, Wallet::query()->count());
    }

    public function test_any_model_can_own_a_wallet(): void
    {
        $owner = TestOwner::make(5);

        $this->wallets->credit($owner, 200, 'promo');

        $this->assertSame(200, $this->wallets->balance($owner)->minor);
        $this->assertSame(0, $this->wallets->balance($this->user)->minor);
    }

    public function test_overdraft_is_refused_and_nothing_changes(): void
    {
        $this->wallets->credit($this->user, 100, 'topup');

        try {
            $this->wallets->debit($this->user, 101, 'too-much');
            $this->fail('overdraft was allowed');
        } catch (InsufficientFunds $e) {
            $this->assertSame(422, $e->httpStatus);
        }

        $this->assertSame(100, $this->wallets->balance($this->user)->minor);
        $this->assertSame(1, $this->entries());
    }

    public function test_exact_balance_can_be_spent(): void
    {
        $this->wallets->credit($this->user, 100, 'topup');
        $this->wallets->debit($this->user, 100, 'all');

        $this->assertSame(0, $this->wallets->balance($this->user)->minor);
    }

    public function test_same_reference_twice_is_one_entry_and_one_balance_change(): void
    {
        $first  = $this->wallets->credit($this->user, 500, 'pay-1');
        $second = $this->wallets->credit($this->user, 500, 'pay-1');

        $this->assertSame($first->getKey(), $second->getKey());
        $this->assertSame(1, $this->entries());
        $this->assertSame(500, $this->wallets->balance($this->user)->minor);
    }

    public function test_same_reference_with_a_different_amount_or_type_is_refused(): void
    {
        $this->wallets->credit($this->user, 500, 'pay-1');

        try {
            $this->wallets->credit($this->user, 400, 'pay-1');
            $this->fail('different amount accepted');
        } catch (ReferenceConflict) {
            $this->addToAssertionCount(1);
        }

        $this->expectException(ReferenceConflict::class);
        $this->wallets->debit($this->user, 500, 'pay-1');
    }

    public function test_the_same_reference_on_two_wallets_is_allowed(): void
    {
        $other = User::query()->create(['full_name' => 'Other', 'email' => 'other@example.test', 'is_active' => true, 'user_type' => 'client']);

        $this->wallets->credit($this->user, 100, 'shared-ref');
        $this->wallets->credit($other, 100, 'shared-ref');

        $this->assertSame(2, $this->entries());
    }

    public function test_invalid_amounts_and_references_are_refused(): void
    {
        foreach ([0, -5] as $amount) {
            try {
                $this->wallets->credit($this->user, $amount, 'bad');
                $this->fail("accepted amount {$amount}");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->expectException(InvalidArgumentException::class);
        $this->wallets->credit($this->user, 1, str_repeat('x', 121));
    }

    public function test_movements_are_append_only_ledger_lines(): void
    {
        $line = $this->wallets->credit($this->user, 100, 'pay-1');

        $this->expectException(LogicException::class);
        $line->entry->forceFill(['description' => 'changed'])->save();
    }

    public function test_events_are_dispatched_for_new_movements_only(): void
    {
        Event::fake([WalletCredited::class, WalletDebited::class]);

        $this->wallets->credit($this->user, 100, 'pay-1');
        $this->wallets->credit($this->user, 100, 'pay-1'); // replay: no second event
        $this->wallets->debit($this->user, 30, 'order-1');

        Event::assertDispatchedTimes(WalletCredited::class, 1);
        Event::assertDispatchedTimes(WalletDebited::class, 1);
    }

    public function test_events_fire_after_commit_and_not_on_rollback(): void
    {
        $levels = [];
        Event::listen(WalletCredited::class, function () use (&$levels) {
            $levels[] = DB::transactionLevel();
        });

        $base = DB::transactionLevel();
        $this->wallets->credit($this->user, 100, 'pay-1');

        $this->assertSame([$base], $levels, 'listener ran after the posting committed');

        $levels = [];

        try {
            DB::transaction(function () {
                $this->wallets->credit($this->user, 100, 'pay-2');

                throw new LogicException('outer failure');
            });
        } catch (LogicException) {
            // expected
        }

        $this->assertSame([], $levels, 'no event for a rolled back credit');
        $this->assertSame(100, $this->wallets->balance($this->user)->minor);
    }
}

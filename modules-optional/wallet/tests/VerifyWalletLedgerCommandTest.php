<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Ledger\Platform;
use Modules\Wallet\Models\Wallet;
use Modules\Wallet\Services\WalletService;
use Tests\TestCase;

final class VerifyWalletLedgerCommandTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresIdentity();

        $this->user = User::query()->create(['full_name' => 'Verify User', 'email' => 'verify@example.test', 'is_active' => true, 'user_type' => 'client']);

        $wallets = app(WalletService::class);
        $wallets->credit($this->user, 1000, 'a');
        $wallets->debit($this->user, 300, 'b');
        $wallets->credit($this->user, 50, 'c');
    }

    private function walletLine(string $reference)
    {
        $wallet = Wallet::query()->firstOrFail();

        return DB::table('ledger_lines')
            ->join('ledger_entries', 'ledger_entries.id', '=', 'ledger_lines.entry_id')
            ->where('ledger_entries.idempotency_key', "wallet:{$wallet->getKey()}:{$reference}")
            ->where('ledger_lines.account_id', $wallet->ledger_account_id);
    }

    public function test_a_clean_ledger_exits_zero(): void
    {
        $this->artisan('wallet:verify-ledger')->assertExitCode(0);
    }

    public function test_an_empty_system_exits_zero(): void
    {
        DB::table('wallets')->delete();
        DB::table('ledger_lines')->delete();

        $this->artisan('wallet:verify-ledger')->assertExitCode(0);
    }

    public function test_a_tampered_line_exits_one(): void
    {
        DB::table('ledger_lines')->whereIn('id', $this->walletLine('b')->pluck('ledger_lines.id'))->update(['amount' => 1]);

        $this->artisan('wallet:verify-ledger')->assertExitCode(1);
    }

    public function test_a_deleted_wallet_line_exits_one(): void
    {
        DB::table('ledger_lines')->whereIn('id', $this->walletLine('b')->pluck('ledger_lines.id'))->delete();

        $this->artisan('wallet:verify-ledger')->assertExitCode(1);
    }

    public function test_a_wallet_pointing_at_another_account_exits_one(): void
    {
        $platformAccount = DB::table('ledger_accounts')->where('owner_type', Platform::TYPE)->value('id');

        DB::table('wallets')->update(['ledger_account_id' => $platformAccount]);

        $this->artisan('wallet:verify-ledger')->assertExitCode(1);
    }

    public function test_a_negative_credit_balance_exits_one(): void
    {
        DB::table('ledger_lines')->whereIn('id', $this->walletLine('a')->pluck('ledger_lines.id'))->update(['amount' => 1]);

        $this->artisan('wallet:verify-ledger')->assertExitCode(1);
    }
}

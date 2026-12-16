<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Modules\Ledger\Models\LedgerEntry;
use Modules\Ledger\Testing\RunsParallelWorkers;
use Modules\Wallet\Exceptions\InsufficientFunds;
use Modules\Wallet\Services\WalletService;
use Tests\TestCase;

/**
 * Proves the ledger's row locks and locking reads through the wallet. It needs a real server database
 * (MySQL or PostgreSQL) with committed data visible to a second process, so it is skipped on sqlite.
 * A skip is NOT a pass: run this against MySQL before trusting the module in a project.
 */
final class WalletConcurrencyTest extends TestCase
{
    use DatabaseTruncation;
    use RunsParallelWorkers;

    private const LOCK_ACCOUNTS = 'Modules\Ledger\Models\LedgerAccount::query()->orderBy("id")->lockForUpdate()->get();';

    /** Worker code: $s the wallet service, $u the race user. */
    private const SETUP = '$s = app(Modules\Wallet\Services\WalletService::class); $u = App\Models\User::query()->where("email", "race@example.test")->firstOrFail();';

    /**
     * Skips before the app boots: DatabaseTruncation on sqlite in memory would mark the database as
     * migrated, and RefreshDatabase tests that run after it would then find no tables.
     */
    protected function setUp(): void
    {
        if ((getenv('DB_CONNECTION') ?: ($_ENV['DB_CONNECTION'] ?? null)) === 'sqlite') {
            $this->markTestSkipped('needs MySQL: sqlite in memory cannot prove row locks');
        }

        parent::setUp();
        $this->requiresIdentity();
    }

    /** This test commits real rows (workers are separate processes), so it removes them, or later tests that count rows would see them. */
    protected function tearDown(): void
    {
        if (isset($this->app)) {
            DB::table('wallets')->delete();
            DB::table('ledger_lines')->delete();
            DB::table('ledger_entries')->delete();
            DB::table('ledger_accounts')->delete();
            DB::table('users')->where('email', 'race@example.test')->delete();
        }

        parent::tearDown();
    }

    public function test_a_debit_that_waited_for_the_lock_sees_the_committed_debit(): void
    {
        $user = $this->funded(1000);

        $worker = $this->holdLocksInWorker(self::LOCK_ACCOUNTS, self::SETUP.' $s->debit($u, 600, "first");');

        $refused = false;

        try {
            app(WalletService::class)->debit($user, 600, 'second');
        } catch (InsufficientFunds) {
            $refused = true;
        }

        $this->assertSame('done', $this->finishWorker($worker));
        $this->assertTrue($refused, 'two debits of 600 from 1000 both passed: the overdraft check read a stale balance');
        $this->assertSame(400, app(WalletService::class)->balance($user)->minor);
    }

    public function test_a_repeated_reference_that_waited_for_the_lock_returns_the_first_line(): void
    {
        $user = $this->funded(1000);

        $worker = $this->holdLocksInWorker(self::LOCK_ACCOUNTS, self::SETUP.' $s->credit($u, 10, "same");');

        $line = app(WalletService::class)->credit($user, 10, 'same');

        $this->assertSame('done', $this->finishWorker($worker));
        $this->assertSame(1, LedgerEntry::query()->where('idempotency_key', 'like', '%:same')->count());
        $this->assertSame((int) LedgerEntry::query()->where('idempotency_key', 'like', '%:same')->value('id'), (int) $line->entry_id);
        $this->assertSame(1010, app(WalletService::class)->balance($user)->minor);
    }

    public function test_parallel_debits_never_overdraw_and_never_double_apply(): void
    {
        $user = $this->funded(1000);

        // 8 workers each try to spend 300 (only 3 fit) and every worker repeats one shared reference.
        $outputs = $this->runWorkers(array_map(fn (int $i): string => self::SETUP.sprintf(
            ' try { $s->debit($u, 300, "worker-%d"); echo "ok "; } catch (Modules\Wallet\Exceptions\InsufficientFunds) { echo "insufficient "; }'
            .' $s->credit($u, 10, "shared"); echo "shared";',
            $i,
        ), range(1, 8)));

        $this->assertSame(8, count(array_filter($outputs, fn (string $out): bool => str_ends_with($out, 'shared'))), implode(' | ', $outputs));
        $this->assertSame(3, count(array_filter($outputs, fn (string $out): bool => str_starts_with($out, 'ok'))), implode(' | ', $outputs));
        $this->assertSame(3, LedgerEntry::query()->where('kind', 'wallet.debit')->count());
        $this->assertSame(1, LedgerEntry::query()->where('idempotency_key', 'like', '%:shared')->count());
        $this->assertSame(1000 - 900 + 10, app(WalletService::class)->balance($user)->minor);

        $this->artisan('wallet:verify-ledger')->assertExitCode(0);
        $this->artisan('ledger:verify')->assertExitCode(0);
    }

    private function funded(int $minor): User
    {
        $user = User::query()->create(['full_name' => 'Race', 'email' => 'race@example.test', 'is_active' => true, 'user_type' => 'client']);
        app(WalletService::class)->credit($user, $minor, 'seed');

        return $user;
    }
}

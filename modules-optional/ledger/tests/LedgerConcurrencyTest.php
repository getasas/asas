<?php

declare(strict_types=1);

namespace Modules\Ledger\Tests;

use App\Support\Money;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Modules\Ledger\AccountType;
use Modules\Ledger\Exceptions\Overdraft;
use Modules\Ledger\Ledger;
use Modules\Ledger\Line;
use Modules\Ledger\Models\LedgerEntry;
use Modules\Ledger\Platform;
use Modules\Ledger\Testing\RunsParallelWorkers;
use Modules\Ledger\Testing\TestOwner;
use Tests\TestCase;

/**
 * Proves the row locks and the locking reads of post(). It needs a server database (MySQL or PostgreSQL)
 * whose committed rows a second process can see, so it is skipped on sqlite. A skip is NOT a pass: run it
 * on MySQL before trusting the ledger in a project.
 *
 * The two "while another posting holds the locks" tests are the REPEATABLE READ case: this process reads
 * before the other commits, waits on the account lock, and must then see the other's committed rows.
 */
final class LedgerConcurrencyTest extends TestCase
{
    use DatabaseTruncation;
    use RunsParallelWorkers;

    /** A worker that locks every ledger account (in id order, as post() does) and holds them. */
    private const LOCK_ACCOUNTS = 'Modules\Ledger\Models\LedgerAccount::query()->orderBy("id")->lockForUpdate()->get();';

    /** Worker code: $l the ledger, $o owner 1, $p the platform, $m(int) SAR money. */
    private const SETUP = '$l = app(Modules\Ledger\Ledger::class); $o = Modules\Ledger\Testing\TestOwner::query()->findOrFail(1); $p = new Modules\Ledger\Platform; $m = fn ($v) => App\Support\Money::ofMinor($v, "SAR");';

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
    }

    protected function tearDown(): void
    {
        if (! isset($this->app)) {
            return;
        }

        if (DB::connection()->getDriverName() !== 'sqlite') {
            DB::table('ledger_lines')->delete();
            DB::table('ledger_entries')->delete();
            DB::table('ledger_accounts')->delete();
            DB::table('ledger_test_owners')->delete();
        }

        parent::tearDown();
    }

    public function test_a_debit_that_waited_for_the_lock_sees_the_committed_debit_and_is_refused(): void
    {
        $owner = $this->seedEarnings(1000);

        $worker = $this->holdLocksInWorker(
            self::LOCK_ACCOUNTS,
            self::SETUP.' $l->post("first", "settlement", [Modules\Ledger\Line::debit($o, "earnings", $m(600))->noOverdraft(), Modules\Ledger\Line::credit($p, "receivable", $m(600))]);',
        );

        $refused = false;

        try {
            $this->settle($owner, 'second', 600);
        } catch (Overdraft) {
            $refused = true;
        }

        $this->assertSame('done', $this->finishWorker($worker));
        $this->assertTrue($refused, 'two debits of 600 from 1000 both passed: the overdraft check read a stale balance');
        $this->assertSame(400, app(Ledger::class)->balance($owner, AccountType::EARNINGS)->minor);
    }

    public function test_a_repeated_key_that_waited_for_the_lock_returns_the_committed_entry(): void
    {
        $owner = $this->seedEarnings(1000);

        $worker = $this->holdLocksInWorker(
            self::LOCK_ACCOUNTS,
            self::SETUP.' $l->post("same", "adjust", [Modules\Ledger\Line::debit($p, "adjustment", $m(10)), Modules\Ledger\Line::credit($o, "earnings", $m(10))]);',
        );

        $entry = app(Ledger::class)->post('same', 'adjust', [
            Line::debit(new Platform, AccountType::ADJUSTMENT, Money::ofMinor(10, 'SAR')),
            Line::credit($owner, AccountType::EARNINGS, Money::ofMinor(10, 'SAR')),
        ]);

        $this->assertSame('done', $this->finishWorker($worker));
        $this->assertTrue($entry->replayed);
        $this->assertSame(1, LedgerEntry::query()->where('idempotency_key', 'same')->count());
        $this->assertSame(1010, app(Ledger::class)->balance($owner, AccountType::EARNINGS)->minor);
    }

    public function test_parallel_posts_never_overdraw_and_never_double_apply(): void
    {
        $owner = $this->seedEarnings(1000);

        // 8 workers each try to clear 300 of earnings (only 3 fit) and every worker repeats one shared key.
        $outputs = $this->runWorkers(array_map(fn (int $i): string => self::SETUP.sprintf(
            ' try { $l->post("worker-%d", "settlement", [Modules\Ledger\Line::debit($o, "earnings", $m(300))->noOverdraft(), Modules\Ledger\Line::credit($p, "receivable", $m(300))]); echo "ok "; } catch (Modules\Ledger\Exceptions\Overdraft) { echo "overdraft "; }'
            .' $l->post("shared", "adjust", [Modules\Ledger\Line::debit($p, "adjustment", $m(10)), Modules\Ledger\Line::credit($o, "earnings", $m(10))]); echo "shared";',
            $i,
        ), range(1, 8)));

        $this->assertSame(8, count(array_filter($outputs, fn (string $out): bool => str_ends_with($out, 'shared'))), implode(' | ', $outputs));
        $this->assertSame(3, count(array_filter($outputs, fn (string $out): bool => str_starts_with($out, 'ok'))), implode(' | ', $outputs));
        $this->assertSame(3, LedgerEntry::query()->where('kind', 'settlement')->count());
        $this->assertSame(1, LedgerEntry::query()->where('idempotency_key', 'shared')->count());
        $this->assertSame(1000 - 900 + 10, app(Ledger::class)->balance($owner, AccountType::EARNINGS)->minor);

        $this->artisan('ledger:verify')->assertExitCode(0);
    }

    private function seedEarnings(int $minor): TestOwner
    {
        $owner = TestOwner::make(1);

        app(Ledger::class)->post('seed', 'seed', [
            Line::debit(new Platform, AccountType::RECEIVABLE, Money::ofMinor($minor, 'SAR')),
            Line::credit($owner, AccountType::EARNINGS, Money::ofMinor($minor, 'SAR')),
        ]);

        // The accounts the workers touch must exist before they lock them.
        app(Ledger::class)->open(new Platform, AccountType::ADJUSTMENT, 'SAR');

        return $owner;
    }

    private function settle(TestOwner $owner, string $key, int $minor): LedgerEntry
    {
        return app(Ledger::class)->post($key, 'settlement', [
            Line::debit($owner, AccountType::EARNINGS, Money::ofMinor($minor, 'SAR'))->noOverdraft(),
            Line::credit(new Platform, AccountType::RECEIVABLE, Money::ofMinor($minor, 'SAR')),
        ]);
    }
}

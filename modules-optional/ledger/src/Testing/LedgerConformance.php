<?php

declare(strict_types=1);

namespace Modules\Ledger\Testing;

use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Modules\Ledger\Models\LedgerEntry;
use Modules\Ledger\Models\LedgerLine;
use Modules\Ledger\Support\Allocator;
use Modules\Ledger\Support\VatLine;

/**
 * The conformance test every money module passes before it is merged (council 2026-12-09).
 *
 * Use it in a test class of the module that refreshes the database:
 *
 *   final class WalletConformanceTest extends TestCase
 *   {
 *       use RefreshDatabase, LedgerConformance;
 *
 *       protected function conformancePost(string $key): void
 *       {
 *           app(WalletService::class)->credit($this->user, 1000, $key);   // the module's own API
 *       }
 *   }
 *
 * conformancePost() makes one ordinary movement through the module's own API, with $key as its business
 * reference. Optional: conformanceSplit() returns the module's own split of a total (for example a
 * commission and the provider's share), so its rounding is checked too.
 *
 * What it proves: every entry balances and `ledger:verify` passes; replaying a reference posts nothing;
 * the shared rounding rules give the fixed results below and lose no minor unit; many postings on one
 * account in a row stay consistent.
 * What it cannot prove on sqlite: row locks under real parallel requests. The ledger's own
 * LedgerConcurrencyTest proves them on MySQL for post(), which every module goes through; a module that
 * reads a balance and then decides outside post() is not covered and needs its own MySQL race test.
 */
trait LedgerConformance
{
    /** One ordinary movement through the module's own API, using $key as the business reference. */
    abstract protected function conformancePost(string $key): void;

    /**
     * The module's own split of a total into parts, or null when it splits nothing.
     *
     * @return list<Money>|null
     */
    protected function conformanceSplit(Money $total): ?array
    {
        return null;
    }

    public function test_conformance_every_entry_balances(): void
    {
        $this->conformancePost('conformance-balance-1');
        $this->conformancePost('conformance-balance-2');

        $this->assertGreaterThan(0, LedgerEntry::query()->count(), 'the module must post through the ledger');
        $this->assertSame(0, LedgerLine::query()->select('entry_id')->groupBy('entry_id')->havingRaw('SUM(amount) <> 0')->count());
        $this->artisan('ledger:verify')->assertExitCode(0);
    }

    public function test_conformance_replay_posts_nothing(): void
    {
        $this->conformancePost('conformance-replay');
        $entries = LedgerEntry::query()->count();
        $lines   = LedgerLine::query()->count();

        $this->conformancePost('conformance-replay');

        $this->assertSame($entries, LedgerEntry::query()->count(), 'a replayed reference must not post a new entry');
        $this->assertSame($lines, LedgerLine::query()->count());
    }

    public function test_conformance_rounding_is_stable(): void
    {
        // rate_part_half_up: [total, currency, rate, part, rest]
        $rateCases = [
            [10000, 'SAR', '15', 1500, 8500],
            [1, 'SAR', '15', 0, 1],
            [5, 'SAR', '10', 1, 4],      // 0.5 rounds up
            [3, 'SAR', '50', 2, 1],      // 1.5 rounds up
            [-5, 'SAR', '10', -1, -4],   // half away from zero
            [1005, 'KWD', '12.5', 126, 879],
        ];

        foreach ($rateCases as [$total, $currency, $rate, $part, $rest]) {
            $split = Allocator::ratePart(Money::ofMinor($total, $currency), $rate);
            $this->assertSame([$part, $rest], [$split['part']->minor, $split['rest']->minor], "ratePart({$total} {$currency}, {$rate}%)");
        }

        // remainder_to_first
        $this->assertSame([34, 33, 33], array_map(fn (Money $m): int => $m->minor, Allocator::equal(Money::ofMinor(100, 'SAR'), 3)));
        $this->assertSame([35, 33, 33], array_map(fn (Money $m): int => $m->minor, Allocator::equal(Money::ofMinor(101, 'SAR'), 3)));

        // VAT per line, total = sum of lines (three lines of 0.03 at 15%: 0 VAT each, so 0, not 0.01 on the total)
        $lines = [VatLine::fromNet(Money::ofMinor(3, 'SAR'), '15'), VatLine::fromNet(Money::ofMinor(3, 'SAR'), '15'), VatLine::fromNet(Money::ofMinor(3, 'SAR'), '15')];
        $total = VatLine::total($lines);
        $this->assertSame([9, 0, 9], [$total['net']->minor, $total['vat']->minor, $total['gross']->minor]);
        $this->assertSame([50, 383], [VatLine::fromNet(Money::ofMinor(333, 'SAR'), '15')->vat->minor, VatLine::fromNet(Money::ofMinor(333, 'SAR'), '15')->gross->minor]);
        $this->assertSame([15, 100], [VatLine::fromGross(Money::ofMinor(115, 'SAR'), '15')->vat->minor, VatLine::fromGross(Money::ofMinor(115, 'SAR'), '15')->net->minor]);

        // The module's own split: parts add up to the total and the same input gives the same parts.
        foreach ([1, 2, 3, 5, 7, 99, 100, 101, 333, 1001, 999_999] as $minor) {
            $total = Money::ofMinor($minor, 'SAR');
            $parts = $this->conformanceSplit($total);

            if ($parts === null) {
                break;
            }

            $this->assertSame($minor, array_sum(array_map(fn (Money $m): int => $m->minor, $parts)), "split of {$minor} loses or invents a minor unit");
            $this->assertEquals($parts, $this->conformanceSplit($total), "split of {$minor} is not stable");
        }
    }

    public function test_conformance_many_postings_on_one_account_stay_consistent(): void
    {
        // Interleaved new references and replays, as retries under load would send them.
        for ($i = 1; $i <= 15; $i++) {
            $this->conformancePost("conformance-seq-{$i}");
            $this->conformancePost('conformance-seq-'.max(1, $i - 1));
        }

        $this->assertSame(15, LedgerEntry::query()->where('idempotency_key', 'like', '%conformance-seq-%')->count(), 'each reference posts exactly once (the module keeps the reference in the ledger key)');
        $this->assertSame(0, (int) DB::table('ledger_lines')->select(DB::raw('SUM(amount) as total'))->value('total'));
        $this->artisan('ledger:verify')->assertExitCode(0);
    }
}

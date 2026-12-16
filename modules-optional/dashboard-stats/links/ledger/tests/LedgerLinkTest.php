<?php

declare(strict_types=1);

namespace Modules\DashboardStats\Tests;

use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Modules\DashboardStats\Testing\StatsHelpers;
use Modules\Ledger\AccountType;
use Modules\Ledger\Ledger;
use Modules\Ledger\Line;
use Modules\Ledger\Models\LedgerEntry;
use Modules\Ledger\Platform;
use Tests\TestCase;

/**
 * The platform's money numbers, against entries posted through the ledger's own API with the kinds payments posts.
 * The numbers must equal the ledger's: period by entry time, refunds in the period they are posted, reversals net.
 */
final class LedgerLinkTest extends TestCase
{
    use RefreshDatabase, StatsHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootStats();
        AccountType::register('sales', AccountType::CREDIT, 'Platform revenue from its own sales (test).');
    }

    protected function tearDown(): void
    {
        $this->tearDownStats();
        parent::tearDown();
    }

    private function sar(int $minor): Money
    {
        return Money::ofMinor($minor, 'SAR');
    }

    private function at(string $utc): void
    {
        Carbon::setTestNow($utc);
        CarbonImmutable::setTestNow($utc);
    }

    /** @return array<string, array<string, mixed>> */
    private function money(string $query = 'from=2026-12-10&to=2026-12-12'): array
    {
        $metrics = $this->statsApi('GET', "/admin/stats/money?{$query}", $this->statsSuperAdmin())->assertOk()->json('data.metrics');

        return collect($metrics)->keyBy('key')->all();
    }

    private function seedEntries(): LedgerEntry
    {
        $ledger   = app(Ledger::class);
        $platform = new Platform;
        $provider = User::query()->create(['full_name' => 'P', 'email' => 'p@example.test', 'phone' => '5500000001', 'password' => 'secret-pass-1', 'user_type' => 'client', 'is_active' => true]);

        // Before the period: 21:00 UTC on the 9th is 00:00 on the 10th in Riyadh, so 20:59 UTC is still the 9th.
        $this->at('2026-12-09 20:59:00');
        $ledger->post('t:before', 'payment.paid', [Line::debit($platform, AccountType::RECEIVABLE, $this->sar(99900)), Line::credit($platform, 'sales', $this->sar(99900))]);

        // A split payment of 115.00: 100.00 to the provider, 15.00 to the platform as commission 13.04 and VAT 1.96.
        $this->at('2026-12-10 10:00:00');
        $ledger->post('t:split:to', 'payment.paid_split', [Line::debit($platform, AccountType::RECEIVABLE, $this->sar(10000)), Line::credit($provider, AccountType::EARNINGS, $this->sar(10000))]);
        $commission = $ledger->post('t:split:platform', 'payment.paid_commission', [
            Line::debit($platform, AccountType::RECEIVABLE, $this->sar(1500)),
            Line::credit($platform, AccountType::COMMISSION, $this->sar(1304)),
            Line::credit($platform, AccountType::VAT_PAYABLE, $this->sar(196)),
        ], null, [], null, '15');

        // A payment with no split: all the platform's own sale.
        $this->at('2026-12-10 21:00:00'); // 00:00 on the 11th in Riyadh
        $ledger->post('t:own', 'payment.paid', [Line::debit($platform, AccountType::RECEIVABLE, $this->sar(5000)), Line::credit($platform, 'sales', $this->sar(5000))]);

        // A refund of 20.00 of that sale, posted on the 11th.
        $this->at('2026-12-11 08:00:00');
        $ledger->post('t:refund', 'payment.refunded', [Line::debit($platform, AccountType::REFUNDS, $this->sar(2000)), Line::credit($platform, AccountType::RECEIVABLE, $this->sar(2000))]);
        $ledger->post('t:refund:platform', 'payment.refund_split', [Line::debit($platform, 'sales', $this->sar(2000)), Line::credit($platform, AccountType::REFUNDS, $this->sar(2000))]);

        // After the period.
        $this->at('2026-12-12 21:00:00');
        $ledger->post('t:after', 'payment.paid', [Line::debit($platform, AccountType::RECEIVABLE, $this->sar(77700)), Line::credit($platform, 'sales', $this->sar(77700))]);

        $this->at('2026-12-14 06:00:00');

        return $commission;
    }

    public function test_the_numbers_equal_the_ledger_for_the_period(): void
    {
        $this->seedEntries();

        $m = $this->money();

        $this->assertSame(16500, $m['ledger.gross_sales']['value']['minor']);   // 100.00 + 15.00 + 50.00; the entries outside the range are not in it
        $this->assertSame(2000, $m['ledger.refunds']['value']['minor']);
        $this->assertSame(1304, $m['ledger.commission']['value']['minor']);
        $this->assertSame(196, $m['ledger.vat']['value']['minor']);
        $this->assertSame(3000, $m['ledger.sales']['value']['minor']);           // 50.00 sold, 20.00 refunded
        $this->assertSame('165.00', $m['ledger.gross_sales']['value']['amount']);
    }

    public function test_a_refund_counts_in_the_period_it_is_posted_not_the_sales(): void
    {
        $this->seedEntries();

        $this->assertSame(0, $this->money('from=2026-12-10&to=2026-12-10')['ledger.refunds']['value']['minor']);
        $this->assertSame(2000, $this->money('from=2026-12-11&to=2026-12-11')['ledger.refunds']['value']['minor']);
    }

    public function test_a_reversal_nets_the_commission_it_reverses(): void
    {
        $commission = $this->seedEntries();
        $this->at('2026-12-11 12:00:00');
        app(Ledger::class)->reverse($commission, 't:reverse', 'test');
        $this->at('2026-12-14 06:00:00');

        $this->assertSame(0, $this->money()['ledger.commission']['value']['minor']);
        $this->assertSame(0, $this->money()['ledger.vat']['value']['minor']);
        $this->assertSame(1304, $this->money('from=2026-12-10&to=2026-12-10')['ledger.commission']['value']['minor']); // the day before the reversal still shows it
    }

    public function test_the_series_is_by_local_day_and_sums_to_the_value(): void
    {
        $this->seedEntries();

        $series = $this->money('from=2026-12-10&to=2026-12-12&series=1')['ledger.gross_sales']['series'];

        $this->assertSame([
            ['at' => '2026-12-10', 'value' => ['minor' => 11500, 'amount' => '115.00']],
            ['at' => '2026-12-11', 'value' => ['minor' => 5000, 'amount' => '50.00']],  // 21:00 UTC is already the 11th in Riyadh
            ['at' => '2026-12-12', 'value' => ['minor' => 0, 'amount' => '0.00']],
        ], $series);
    }

    public function test_nothing_posted_reads_zero_and_money_is_never_cached(): void
    {
        config(['dashboard-stats.cache_ttl' => 300]);

        $this->assertSame(0, $this->money()['ledger.gross_sales']['value']['minor']);

        $this->seedEntries();

        $this->assertSame(16500, $this->money()['ledger.gross_sales']['value']['minor']); // a cache would still say 0
    }

    public function test_the_money_route_is_the_only_place_these_numbers_appear(): void
    {
        $this->seedEntries();

        $keys = collect($this->statsApi('GET', '/admin/stats?from=2026-12-10&to=2026-12-12', $this->statsSuperAdmin())->assertOk()->json('data.metrics'))->pluck('key');

        $this->assertEmpty($keys->filter(fn (string $key) => str_starts_with($key, 'ledger.')));
    }
}

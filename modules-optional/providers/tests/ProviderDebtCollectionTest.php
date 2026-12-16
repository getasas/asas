<?php

declare(strict_types=1);

namespace Modules\Providers\Tests;

use App\Models\User;
use App\Notifications\GeneralNotification;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Ledger\AccountType;
use Modules\Ledger\Ledger;
use Modules\Ledger\Line;
use Modules\Ledger\Models\LedgerEntry;
use Modules\Ledger\Platform;
use Modules\Payments\Models\PaymentDestination;
use Modules\Providers\Exceptions\ProviderDebtNotAllowed;
use Modules\Providers\Models\Provider;
use Modules\Providers\Services\ProviderDebts;
use Modules\Providers\Services\ProviderMoney;
use Modules\Providers\Testing\ProvidersHelpers;
use Tests\TestCase;

/**
 * A provider's debt is collected by hand (lead, 2026-12-13): paid by transfer or written off with a reason, oldest first,
 * once per reference. Block-on-debt looks only at what is older than 30 days. The owner hears of a debt when it is
 * created and once when it becomes overdue.
 */
final class ProviderDebtCollectionTest extends TestCase
{
    use ProvidersHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootProviders();
    }

    private function owe(Provider|PaymentDestination $owner, int $minor, string $key, ?int $daysAgo = null): void
    {
        $entry = app(Ledger::class)->post("test:{$key}", 'payment.chargeback_split', [
            Line::debit($owner, AccountType::PROVIDER_OWES, Money::ofMinor($minor, 'SAR')),
            Line::credit(new Platform, AccountType::RECEIVABLE, Money::ofMinor($minor, 'SAR')),
        ], null, ['payment_id' => 7, 'chargeback_reference' => "dp-{$key}"]);

        if ($daysAgo !== null) {
            DB::table('ledger_entries')->where('id', $entry->id)->update(['created_at' => now()->subDays($daysAgo)]);
        }
    }

    /** @return array{0: Provider, 1: User} */
    private function provider(): array
    {
        $owner = $this->client();

        return [$this->activeProvider($owner), $owner];
    }

    private function debts(): ProviderDebts
    {
        return app(ProviderDebts::class);
    }

    private static function sar(int $minor): Money
    {
        return Money::ofMinor($minor, 'SAR');
    }

    public function test_block_on_debt_blocks_only_while_part_of_the_debt_is_older_than_thirty_days(): void
    {
        [$provider, $owner] = $this->provider();
        config(['providers.block_on_debt' => true, 'providers.new_work_abilities' => ['profile.edit']]);
        $put = fn () => $this->api('PUT', "/provider/{$provider->id}/profile", $owner, ['description_ar' => 'x']);

        $this->owe($provider, 2000, 'fresh', 5);
        $put()->assertOk(); // a fresh debt does not block

        $this->owe($provider, 3000, 'old', 40);
        $put()->assertStatus(403)->assertJsonPath('data.error_code', 'PROVIDER_HAS_DEBT');

        // Paying 30.00 clears the oldest part: what is left (20.00, 5 days old) is not overdue, so the block lifts.
        $this->debts()->close($provider, ProviderDebts::PAID, self::sar(3000), 'trf-1');
        $this->assertSame(2000, app(ProviderMoney::class)->owes($provider)->minor);
        $this->assertSame(0, $this->debts()->overdue($provider)->minor);
        $put()->assertOk();
    }

    public function test_paid_by_transfer_clears_the_oldest_debt_first_once_per_reference(): void
    {
        [$provider] = $this->provider();
        $this->owe($provider, 1000, 'a', 50);
        $this->owe($provider, 1000, 'b', 3);

        $first = $this->debts()->close($provider, ProviderDebts::PAID, self::sar(1000), 'trf-9', 'bank ref 9');
        $again = $this->debts()->close($provider, ProviderDebts::PAID, self::sar(1000), 'trf-9');

        $this->assertSame($first->getKey(), $again->getKey());
        $this->assertSame('provider.debt_paid', $first->kind);
        $this->assertSame(1000, app(ProviderMoney::class)->owes($provider)->minor);
        $this->assertSame(1000, app(Ledger::class)->balance(new Platform, ProviderDebts::COLLECTED, 'SAR')->minor);
        $this->assertEqualsWithDelta(3, app(ProviderMoney::class)->oldestOpenDebtAt($provider)->diffInDays(now()), 1);

        try {
            $this->debts()->close($provider, ProviderDebts::PAID, self::sar(500), 'trf-9');
            $this->fail('A conflict was expected.');
        } catch (ProviderDebtNotAllowed $e) {
            $this->assertSame('PROVIDER_DEBT_REFERENCE_CONFLICT', $e->errorCode);
        }

        $this->expectException(ProviderDebtNotAllowed::class);
        $this->debts()->close($provider, ProviderDebts::PAID, self::sar(1001), 'trf-10'); // more than is open
    }

    public function test_a_payment_spreads_over_the_providers_destinations_oldest_first(): void
    {
        if (! class_exists(PaymentDestination::class)) {
            $this->markTestSkipped('The payments module is not installed.');
        }

        [$provider] = $this->provider();
        $old        = PaymentDestination::query()->forceCreate(['driver' => 'stub', 'destination' => 'dest_old']);
        $new        = PaymentDestination::query()->forceCreate(['driver' => 'stub', 'destination' => 'dest_new']);
        $old->linkTo($provider);
        $new->linkTo($provider);
        $this->owe($new, 2000, 'new', 2);
        $this->owe($old, 1500, 'old', 45);

        $this->debts()->close($provider, ProviderDebts::PAID, self::sar(2000), 'trf-x');

        $ledger = app(Ledger::class);
        $this->assertSame(0, $ledger->balance($old, AccountType::PROVIDER_OWES, 'SAR')->minor);
        $this->assertSame(1500, $ledger->balance($new, AccountType::PROVIDER_OWES, 'SAR')->minor);
        $this->artisan('ledger:verify')->assertExitCode(0);
    }

    public function test_a_write_off_needs_a_reason_and_the_permission_and_shows_in_the_detail(): void
    {
        [$provider] = $this->provider();
        $this->owe($provider, 2500, 'w', 35);
        $path = "/admin/providers/{$provider->id}/debt";

        $this->api('POST', "{$path}/write-off", $this->staff(['admin.providers.debts']), ['amount' => 2500, 'reference' => 'wo-1', 'reason' => 'Closed shop'])->assertForbidden();
        $admin = $this->staff(['admin.providers.debts.show', 'admin.providers.debts.write-off']);
        $this->api('POST', "{$path}/write-off", $admin, ['amount' => 2500, 'reference' => 'wo-1'])->assertStatus(422);
        $this->api('POST', "{$path}/write-off", $admin, ['amount' => 2500, 'reference' => 'wo-1', 'reason' => 'Closed shop'])->assertOk()
            ->assertJsonPath('data.open.minor', 0);
        $this->api('POST', "{$path}/write-off", $admin, ['amount' => 2500, 'reference' => 'wo-1', 'reason' => 'Closed shop'])->assertOk(); // the same again: nothing new

        $this->assertSame(1, LedgerEntry::query()->where('kind', 'provider.debt_written_off')->count());
        $this->assertSame(2500, app(Ledger::class)->balance(new Platform, ProviderDebts::WRITTEN_OFF, 'SAR')->minor);

        $detail = $this->api('GET', $path, $admin)->assertOk()->json('data');
        $this->assertSame([], $detail['debts']);
        $this->assertSame([['write_off', 'wo-1', 'Closed shop', 2500]], array_map(fn ($c) => [$c['action'], $c['reference'], $c['reason'], $c['amount']['minor']], $detail['closed']));
    }

    public function test_the_detail_lists_each_open_debt_with_its_source(): void
    {
        [$provider] = $this->provider();
        $this->owe($provider, 1000, 'one', 40);
        $this->owe($provider, 700, 'two', 2);

        $detail = $this->api('GET', "/admin/providers/{$provider->id}/debt", $this->superAdmin())->assertOk()->json('data');

        $this->assertSame(1700, $detail['open']['minor']);
        $this->assertSame(1000, $detail['overdue']['minor']);
        $this->assertSame(['dp-one', 'dp-two'], array_column($detail['debts'], 'chargeback'));
        $this->assertSame('payment.chargeback_split', $detail['debts'][0]['kind']);
        $this->assertSame(40, $detail['days_open']);
        $this->api('POST', "/admin/providers/{$provider->id}/debt/paid", $this->superAdmin(), ['amount' => 1000, 'reference' => 'trf-api'])->assertOk()
            ->assertJsonPath('data.open.minor', 700)->assertJsonPath('data.overdue.minor', 0);
    }

    public function test_the_owner_hears_of_a_debt_when_it_is_created_and_once_when_it_is_overdue(): void
    {
        if (! class_exists(GeneralNotification::class)) {
            $this->markTestSkipped('notifications module not installed');
        }

        [$provider, $owner] = $this->provider();
        $this->owe($provider, 1200, 'n1');

        $this->assertSame(1, $owner->notifications()->count());
        $this->assertSame('provider_debt_created', $owner->notifications()->first()->data['payload']['scenario']);

        DB::table('ledger_entries')->where('idempotency_key', 'test:n1')->update(['created_at' => now()->subDays(31)]);
        $this->artisan('providers:alert-debts')->assertSuccessful();
        $this->assertSame(2, $owner->notifications()->count());

        $this->travel(8)->days();
        $this->artisan('providers:alert-debts')->assertSuccessful();
        $this->assertSame(2, $owner->notifications()->count(), 'the provider is told once; admins get the weekly repeat');
    }
}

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
use Modules\Ledger\Platform;
use Modules\Providers\Models\Provider;
use Modules\Providers\Services\ProviderMoney;
use Modules\Providers\Testing\ProvidersHelpers;
use Tests\TestCase;

final class ProvidersDebtTest extends TestCase
{
    use ProvidersHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootProviders();
    }

    private function earn(Provider $provider, int $minor, string $key = 'e1'): void
    {
        app(Ledger::class)->post("test:{$key}", 'payment.captured', [
            Line::debit(new Platform, AccountType::RECEIVABLE, Money::ofMinor($minor, 'SAR')),
            Line::credit($provider, AccountType::EARNINGS, Money::ofMinor($minor, 'SAR')),
        ]);
    }

    /** A refund the provider has not covered: it owes the platform. */
    private function owe(Provider $provider, int $minor, string $key = 'd1', ?int $daysAgo = null): void
    {
        $entry = app(Ledger::class)->post("test:{$key}", 'refund.debt', [
            Line::debit($provider, AccountType::PROVIDER_OWES, Money::ofMinor($minor, 'SAR')),
            Line::credit(new Platform, AccountType::RECEIVABLE, Money::ofMinor($minor, 'SAR')),
        ]);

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

    public function test_earnings_are_read_from_the_ledger_in_sar(): void
    {
        [$provider, $owner] = $this->provider();
        $this->earn($provider, 17250);

        $this->api('GET', "/provider/{$provider->id}/earnings", $owner)->assertOk()
            ->assertJsonPath('data.currency', 'SAR');
        $this->assertSame(17250, app(ProviderMoney::class)->earnings($provider)->minor);
    }

    public function test_earnings_show_a_net_line_after_the_debt(): void
    {
        [$provider, $owner] = $this->provider();
        $this->earn($provider, 17250);
        $this->owe($provider, 5000);

        $this->api('GET', "/provider/{$provider->id}/earnings", $owner)->assertOk()
            ->assertJsonPath('data.earnings.minor', 17250)->assertJsonPath('data.owes.minor', 5000)
            ->assertJsonPath('data.net.minor', 12250)->assertJsonPath('data.net.amount', '122.50');
    }

    public function test_block_on_debt_off_never_blocks_and_on_blocks_only_new_work(): void
    {
        [$provider, $owner] = $this->provider();
        $this->owe($provider, 5000, 'd1', 31);
        $p = "/provider/{$provider->id}";

        config(['providers.block_on_debt' => false, 'providers.new_work_abilities' => ['profile.edit']]);
        $this->api('PUT', "{$p}/profile", $owner, ['description_ar' => 'a'])->assertOk();

        config(['providers.block_on_debt' => true]);
        $this->api('PUT', "{$p}/profile", $owner, ['description_ar' => 'b'])->assertStatus(403);
        $this->api('GET', "{$p}/profile", $owner)->assertOk(); // not new work
        $this->api('GET', "{$p}/earnings", $owner)->assertOk();
    }

    public function test_paying_the_debt_lifts_the_block(): void
    {
        [$provider, $owner] = $this->provider();
        config(['providers.block_on_debt' => true, 'providers.new_work_abilities' => ['profile.edit']]);
        $this->owe($provider, 5000, 'd1', 31);
        $this->api('PUT', "/provider/{$provider->id}/profile", $owner, ['description_ar' => 'x'])->assertStatus(403);

        app(Ledger::class)->post('test:settle', 'settlement', [
            Line::debit(new Platform, AccountType::RECEIVABLE, Money::ofMinor(5000, 'SAR')),
            Line::credit($provider, AccountType::PROVIDER_OWES, Money::ofMinor(5000, 'SAR')),
        ]);

        $this->api('PUT', "/provider/{$provider->id}/profile", $owner, ['description_ar' => 'x'])->assertOk();
    }

    public function test_the_admin_sees_open_debts_oldest_first_with_their_age(): void
    {
        [$a]    = $this->provider();
        [$b]    = $this->provider();
        [$none] = $this->provider();
        $this->owe($b, 2500, 'b', 5);
        $this->owe($a, 10000, 'a', 40);

        $rows = $this->api('GET', '/admin/providers/debts', $this->superAdmin())->assertOk()->json('data');

        $this->assertSame([$a->id, $b->id], array_column($rows, 'provider_id'));
        $this->assertSame(['SAR', 10000, '100.00', 40], [$rows[0]['currency'], $rows[0]['owes']['minor'], $rows[0]['owes']['amount'], $rows[0]['days_open']]);
        $this->assertNotContains($none->id, array_column($rows, 'provider_id'));
        $this->api('GET', '/admin/providers/debts', $this->staff([]))->assertForbidden();
    }

    public function test_the_age_of_a_debt_is_that_of_what_is_still_open(): void
    {
        [$provider] = $this->provider();
        $this->owe($provider, 1000, 'old', 50);
        $this->owe($provider, 1000, 'new', 3);
        app(Ledger::class)->post('test:part', 'settlement', [
            Line::debit(new Platform, AccountType::RECEIVABLE, Money::ofMinor(1000, 'SAR')),
            Line::credit($provider, AccountType::PROVIDER_OWES, Money::ofMinor(1000, 'SAR')),
        ]);

        $since = app(ProviderMoney::class)->oldestOpenDebtAt($provider);

        $this->assertEqualsWithDelta(3, $since->diffInDays(now()), 1, 'the old debt was cleared first');
    }

    public function test_the_alert_goes_to_holders_of_the_permission_after_thirty_days_and_repeats_weekly(): void
    {
        $this->requiresNotifications();

        [$late]  = $this->provider();
        [$fresh] = $this->provider();
        $this->owe($late, 1000, 'late', 31);
        $this->owe($fresh, 1000, 'fresh', 10);
        $holder   = $this->staff(['admin.providers.debts']);
        $outsider = $this->staff(['admin.providers.index']);

        $this->artisan('providers:alert-debts')->assertSuccessful();

        $this->assertSame(1, $holder->notifications()->count());
        $this->assertSame(0, $outsider->notifications()->count());
        $this->assertSame(0, $this->superAdmin()->notifications()->count(), 'super admins are not notified by default');
        $this->assertNotNull($late->refresh()->debt_alerted_at);
        $this->assertNull($fresh->refresh()->debt_alerted_at);

        $this->artisan('providers:alert-debts')->assertSuccessful();
        $this->assertSame(1, $holder->notifications()->count(), 'not again within 7 days');

        $this->travel(8)->days();
        $this->artisan('providers:alert-debts')->assertSuccessful();
        $this->assertSame(2, $holder->notifications()->count());
    }

    public function test_super_admins_are_notified_when_the_option_is_on(): void
    {
        $this->requiresNotifications();

        [$late] = $this->provider();
        $this->owe($late, 1000, 'late', 31);
        config(['providers.notify_super_admins' => true]);

        $this->artisan('providers:alert-debts')->assertSuccessful();

        $this->assertSame(1, $this->superAdmin()->notifications()->count());
    }

    /** The debt alert is an inbox notification: without the notifications module nothing is sent (a skip is not a pass). */
    private function requiresNotifications(): void
    {
        if (! class_exists(GeneralNotification::class)) {
            $this->markTestSkipped('notifications module not installed');
        }
    }
}

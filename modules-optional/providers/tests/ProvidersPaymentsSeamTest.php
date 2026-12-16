<?php

declare(strict_types=1);

namespace Modules\Providers\Tests;

use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Ledger\AccountType;
use Modules\Ledger\Ledger;
use Modules\Ledger\Line;
use Modules\Ledger\Platform;
use Modules\Payments\Models\PaymentDestination;
use Modules\Providers\Contracts\ProviderMoneySeam;
use Modules\Providers\Services\ProviderMoney;
use Modules\Providers\Support\PaymentsMoneySeam;
use Modules\Providers\Testing\ProvidersHelpers;
use Tests\TestCase;

/** With payments installed, a provider's earnings and debts live on its gateway destination rows. */
final class ProvidersPaymentsSeamTest extends TestCase
{
    use ProvidersHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        if (! class_exists(PaymentDestination::class)) {
            $this->markTestSkipped('The payments module is not installed.');
        }

        parent::setUp();
        $this->bootProviders();
    }

    private function destination(string $id): PaymentDestination
    {
        return PaymentDestination::query()->forceCreate(['driver' => 'stub', 'destination' => $id]);
    }

    private function posting(string $key, $owner, string $type, int $minor, bool $debit = false): void
    {
        $money = Money::ofMinor($minor, 'SAR');

        app(Ledger::class)->post($key, 'test', [
            $debit ? Line::debit($owner, $type, $money) : Line::credit($owner, $type, $money),
            $debit ? Line::credit(new Platform, AccountType::RECEIVABLE, $money) : Line::debit(new Platform, AccountType::RECEIVABLE, $money),
        ]);
    }

    public function test_the_payments_seam_is_bound(): void
    {
        $this->assertInstanceOf(PaymentsMoneySeam::class, app(ProviderMoneySeam::class));
    }

    public function test_setting_the_gateway_destination_links_the_row_payments_already_created(): void
    {
        $owner    = $this->client();
        $provider = $this->activeProvider($owner);
        $row      = $this->destination('dest_A');
        $this->posting('p:1', $row, AccountType::EARNINGS, 9000);

        $this->assertSame(0, app(ProviderMoney::class)->earnings($provider)->minor, 'not linked yet');

        $this->api('PUT', "/admin/providers/{$provider->id}/gateway-destination", $this->superAdmin(), ['gateway_destination_id' => 'dest_A'])->assertOk();

        $this->assertSame($provider->getKey(), $row->refresh()->owner_id);
        $this->assertSame(9000, app(ProviderMoney::class)->earnings($provider)->minor);
        $this->api('GET', "/provider/{$provider->id}/earnings", $owner)->assertOk();
    }

    public function test_a_row_created_after_the_link_is_found_and_old_destinations_keep_their_history(): void
    {
        $provider = $this->activeProvider();
        $old      = $this->destination('dest_old');
        $this->api('PUT', "/admin/providers/{$provider->id}/gateway-destination", $this->superAdmin(), ['gateway_destination_id' => 'dest_old'])->assertOk();
        $this->posting('p:old', $old, AccountType::EARNINGS, 4000);

        $this->api('PUT', "/admin/providers/{$provider->id}/gateway-destination", $this->superAdmin(), ['gateway_destination_id' => 'dest_new'])->assertOk();
        $new = $this->destination('dest_new'); // first payment to the new id creates its row
        $this->posting('p:new', $new, AccountType::EARNINGS, 1000);
        $this->posting('d:new', $new, AccountType::PROVIDER_OWES, 300, debit: true);

        $provider->refresh();
        $money = app(ProviderMoney::class);
        $this->assertSame(5000, $money->earnings($provider)->minor, 'old and new destinations together');
        $this->assertSame(300, $money->owes($provider)->minor);
    }

    public function test_a_destination_linked_to_another_provider_is_not_taken_over(): void
    {
        $mine  = $this->activeProvider();
        $other = $this->activeProvider();
        $row   = $this->destination('dest_shared');
        $row->linkTo($other);
        $this->posting('p:1', $row, AccountType::EARNINGS, 700);

        $this->api('PUT', "/admin/providers/{$mine->id}/gateway-destination", $this->superAdmin(), ['gateway_destination_id' => 'dest_shared'])->assertStatus(409);

        $this->assertNull($mine->refresh()->gateway_destination_id);
        $this->assertSame($other->getKey(), $row->refresh()->owner_id);
        $this->assertSame(0, app(ProviderMoney::class)->earnings($mine)->minor);
        $this->assertSame(700, app(ProviderMoney::class)->earnings($other)->minor);
    }
}

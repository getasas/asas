<?php

declare(strict_types=1);

namespace Modules\Commission\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Modules\Commission\Models\CommissionReconciliationItem;
use Modules\Commission\Services\SettlementReconciler;
use Modules\Commission\Testing\CommissionHelpers;
use Modules\Payments\Services\Chargebacks;
use Tests\TestCase;

final class SettlementReconciliationTest extends TestCase
{
    use CommissionHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootCommission();
        config(['commission.reconcile_tolerance_minor' => 0]);
        Cache::forget('payments.stub.settlement_report');
        Carbon::setTestNow('2026-12-10 12:00:00');
    }

    protected function tearDown(): void
    {
        Cache::forget('payments.stub.settlement_report');
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function window(): array
    {
        return [Carbon::parse('2026-12-10 00:00:00'), Carbon::parse('2026-12-11 00:00:00')];
    }

    public function test_a_gateway_that_paid_what_the_ledger_earned_matches_including_a_refund(): void
    {
        $provider = $this->activeProvider();
        $payment  = $this->pay(10000, 'order-1', ['dest_A' => 9000]);
        $this->pay(5000, 'order-2', ['dest_A' => 4500]);
        $this->link('dest_A', $provider);
        $this->refund($payment, 'rf-1', 10000); // all of order-1: 90.00 is taken back from the destination

        $run = app(SettlementReconciler::class)->run(...$this->window());

        $this->assertNotNull($run);
        $this->assertSame(0, $run->mismatches);
        $item = $run->items->firstOrFail();
        $this->assertSame(['dest_A', 4500, 4500, CommissionReconciliationItem::MATCHED], [$item->destination, (int) $item->ledger_minor, (int) $item->reported_minor, $item->status]);
        $this->assertSame($provider->getKey(), $item->provider_id);
    }

    public function test_a_chargeback_debt_is_not_a_settlement_difference(): void
    {
        $provider = $this->activeProvider();
        $this->pay(10000, 'order-1', ['dest_A' => 9000]);
        $payment = $this->pay(5000, 'order-2', ['dest_A' => 4500]);
        $this->link('dest_A', $provider);
        // The gateway took the chargeback from the platform, not from the destination: the provider owes 45.00, collected by hand.
        app(Chargebacks::class)->record($payment, 'dp-1');

        $run = app(SettlementReconciler::class)->run(...$this->window());

        $item = $run->items->firstOrFail();
        $this->assertSame(0, $run->mismatches);
        $this->assertSame([13500, 13500], [(int) $item->ledger_minor, (int) $item->reported_minor]);
    }

    public function test_a_difference_is_listed_for_the_admin_who_acknowledges_it_with_a_note(): void
    {
        $this->pay(10000, 'order-1', ['dest_A' => 9000]);
        Cache::put('payments.stub.settlement_report', [['destination' => 'dest_A', 'currency' => 'SAR', 'paid_minor' => 8900], ['destination' => 'dest_Z', 'currency' => 'SAR', 'paid_minor' => 100]]);

        $admin = $this->superAdmin();
        $this->api('POST', '/admin/commission/reconciliations', $admin, ['from' => '2026-12-10', 'to' => '2026-12-11'])
            ->assertOk()->assertJsonPath('data.supported', true)->assertJsonPath('data.mismatches', 2)
            ->assertJsonPath('data.items.0.difference.minor', -100)->assertJsonPath('data.items.1.destination', 'dest_Z');

        $item = CommissionReconciliationItem::query()->where('destination', 'dest_A')->firstOrFail();
        $this->api('POST', "/admin/commission/reconciliations/items/{$item->id}/acknowledge", $admin, [])->assertUnprocessable();
        $this->api('POST', "/admin/commission/reconciliations/items/{$item->id}/acknowledge", $admin, ['note' => 'gateway fee of 1.00'])->assertOk()->assertJsonPath('data.status', 'acknowledged');

        $this->api('GET', '/admin/commission/reconciliations', $admin)->assertOk()->assertJsonCount(1, 'data.items');
        $this->api('GET', '/admin/commission/reconciliations/'.$item->reconciliation_id.'?status=mismatch', $admin)->assertOk()->assertJsonCount(1, 'data.items');
    }

    public function test_the_tolerance_lets_a_small_difference_pass(): void
    {
        config(['commission.reconcile_tolerance_minor' => 100]);
        $this->pay(10000, 'order-1', ['dest_A' => 9000]);
        Cache::put('payments.stub.settlement_report', [['destination' => 'dest_A', 'currency' => 'SAR', 'paid_minor' => 8950]]);

        $this->assertSame(0, app(SettlementReconciler::class)->run(...$this->window())->mismatches);
    }

    public function test_a_driver_that_cannot_report_is_not_supported_and_nothing_is_faked(): void
    {
        config(['payments.driver' => 'moyasar', 'payments.drivers.moyasar.secret_key' => 'sk_test']);

        $this->assertFalse(app(SettlementReconciler::class)->supported());
        $this->assertNull(app(SettlementReconciler::class)->run(...$this->window()));
        $this->api('POST', '/admin/commission/reconciliations', $this->superAdmin(), ['from' => '2026-12-10', 'to' => '2026-12-11'])
            ->assertOk()->assertJsonPath('data.supported', false);
        $this->artisan('commission:reconcile')->expectsOutputToContain('cannot report')->assertExitCode(0);
    }
}

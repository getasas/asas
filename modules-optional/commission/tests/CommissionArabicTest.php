<?php

declare(strict_types=1);

namespace Modules\Commission\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Modules\Commission\Services\SettlementReconciler;
use Modules\Commission\Testing\CommissionHelpers;
use Tests\TestCase;

/** Commission answers in Arabic when the request asks for it: its lines come from the module's lang/ar.json. */
final class CommissionArabicTest extends TestCase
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

    public function test_acknowledging_a_matched_line_is_refused_in_arabic(): void
    {
        $provider = $this->activeProvider();
        $this->pay(10000, 'order-1', ['dest_A' => 9000]);
        $this->link('dest_A', $provider);

        $item = app(SettlementReconciler::class)->run(Carbon::parse('2026-12-10 00:00:00'), Carbon::parse('2026-12-11 00:00:00'))->items->firstOrFail();

        $this->withHeader('Accept-Language', 'ar');

        $this->api('POST', "/admin/commission/reconciliations/items/{$item->id}/acknowledge", $this->superAdmin(), ['note' => 'checked'])
            ->assertStatus(409)
            ->assertJsonPath('message', 'لا يوجد ما يستدعي التأكيد: هذا البند مطابق.');
    }
}

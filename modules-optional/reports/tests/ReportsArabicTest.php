<?php

declare(strict_types=1);

namespace Modules\Reports\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Reports\Testing\ReportsHelpers;
use Modules\Reports\Testing\ReportTestItem;
use Modules\Reports\Testing\TestReportTarget;
use Tests\TestCase;

/** Reports answers in Arabic: its lines come from the module's lang/ar.json, the language from Accept-Language. */
final class ReportsArabicTest extends TestCase
{
    use RefreshDatabase, ReportsHelpers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->requiresIdentity();
        ReportTestItem::ensureTable();
        $this->isolateTargets(new TestReportTarget);
    }

    protected function tearDown(): void
    {
        $this->restoreTargets();

        parent::tearDown();
    }

    public function test_the_messages_follow_the_header(): void
    {
        $user = $this->member();
        $item = ReportTestItem::make($this->member()->id);
        $ar   = ['Accept-Language' => 'ar'];
        $body = ['type' => 'test_item', 'id' => $item->id, 'reason' => 'spam'];

        $this->api('POST', '/client/reports', $user, $body, $ar)->assertCreated()->assertJsonPath('message', 'شكرًا لك، تم إرسال بلاغك.');
        $this->api('POST', '/client/reports', $user, $body, $ar)->assertOk()->assertJsonPath('message', 'سبق أن أبلغت عن هذا العنصر، ونحن نراجعه.');
        $this->api('POST', '/client/reports', $user, ['id' => 99999] + $body, $ar)->assertNotFound()->assertJsonPath('message', 'هذا العنصر غير موجود.');
        $this->api('POST', '/client/reports', $this->member(), ['reason' => 'x'] + $body, $ar)->assertStatus(422)->assertJsonPath('message', 'قيمة السبب المختارة غير صحيحة.');
        $this->api('GET', '/client/reports/reasons', $user, [], $ar)->assertJsonPath('data.reasons.0.label', 'محتوى مزعج أو إعلاني');
        $this->api('POST', '/client/reports', $user, $body, ['Accept-Language' => 'en-US'])->assertJsonPath('message', 'You already reported this. We are looking at it.');
    }
}

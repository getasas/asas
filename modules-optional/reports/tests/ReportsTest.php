<?php

declare(strict_types=1);

namespace Modules\Reports\Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Modules\Reports\Models\Report;
use Modules\Reports\Support\ReportTargets;
use Modules\Reports\Testing\ReportsHelpers;
use Modules\Reports\Testing\ReportTestItem;
use Modules\Reports\Testing\TestPlainTarget;
use Modules\Reports\Testing\TestReportTarget;
use Tests\TestCase;

/** The client side: making a report, the 404 rules, the duplicate, the limit, the reasons. */
final class ReportsTest extends TestCase
{
    use RefreshDatabase, ReportsHelpers;

    private User $reporter;

    private User $author;

    protected function setUp(): void
    {
        parent::setUp();

        $this->requiresIdentity();
        ReportTestItem::ensureTable();
        $this->isolateTargets(new TestReportTarget, new TestPlainTarget);

        $this->reporter = $this->member(['full_name' => 'Reporter']);
        $this->author   = $this->member(['full_name' => 'Author']);
    }

    protected function tearDown(): void
    {
        $this->restoreTargets();

        parent::tearDown();
    }

    private function report(?User $as, array $body)
    {
        return $this->api('POST', '/client/reports', $as, $body);
    }

    public function test_a_user_reports_an_item_with_a_reason_and_a_note(): void
    {
        $item = ReportTestItem::make($this->author->id, 'rude text');

        $this->report($this->reporter, ['type' => 'test_item', 'id' => $item->id, 'reason' => 'abusive', 'note' => ' he insulted me '])
            ->assertCreated()
            ->assertJsonPath('data.reason', 'abusive')
            ->assertJsonPath('data.status', 'open')
            ->assertJsonMissingPath('data.decision_note');

        $row = Report::query()->sole();
        $this->assertSame($this->reporter->id, $row->reporter_id);
        $this->assertSame($this->author->id, $row->reported_user_id);
        $this->assertSame('he insulted me', $row->note);
        $this->assertSame('Item #'.$item->id, $row->target_label);
        $this->assertSame(['body' => 'rude text'], $row->snapshot);
        $this->assertSame("{$this->reporter->id}:test_item:{$item->id}", $row->open_key);
    }

    public function test_reporting_the_same_open_item_twice_makes_one_report(): void
    {
        $item = ReportTestItem::make($this->author->id);
        $body = ['type' => 'test_item', 'id' => $item->id, 'reason' => 'spam'];

        $first  = $this->report($this->reporter, $body)->assertCreated()->json('data.id');
        $second = $this->report($this->reporter, ['reason' => 'abusive'] + $body)->assertOk()->json('data.id');

        $this->assertSame($first, $second);
        $this->assertSame(1, Report::query()->count());
        $this->assertSame('spam', Report::query()->sole()->reason);

        // Another person reporting the same item is a second report.
        $this->report($this->member(), $body)->assertCreated();
        $this->assertSame(2, Report::query()->count());
    }

    public function test_an_unknown_type_a_missing_item_and_a_hidden_item_are_the_same_404(): void
    {
        $hidden = ReportTestItem::make($this->author->id, 'x', public: false);
        $ok     = ReportTestItem::make($this->author->id);

        $answers = [
            $this->report($this->reporter, ['type' => 'nothing', 'id' => $ok->id, 'reason' => 'spam']),
            $this->report($this->reporter, ['type' => 'test_item', 'id' => 99999, 'reason' => 'spam']),
            $this->report($this->reporter, ['type' => 'test_item', 'id' => $hidden->id, 'reason' => 'spam']),
        ];

        foreach ($answers as $answer) {
            $answer->assertNotFound()->assertJsonPath('message', 'This item was not found.');
        }

        $this->assertSame(0, Report::query()->count());
    }

    public function test_a_class_name_from_a_request_is_never_resolved(): void
    {
        $this->report($this->reporter, ['type' => User::class, 'id' => $this->author->id, 'reason' => 'spam'])->assertStatus(422);
        $this->report($this->reporter, ['type' => 'users', 'id' => $this->author->id, 'reason' => 'spam'])->assertNotFound();
    }

    public function test_your_own_content_cannot_be_reported(): void
    {
        $mine = ReportTestItem::make($this->reporter->id);

        $this->report($this->reporter, ['type' => 'test_item', 'id' => $mine->id, 'reason' => 'spam'])
            ->assertStatus(422)->assertJsonPath('message', 'You cannot report your own content.');
    }

    public function test_a_user_can_be_reported_but_not_yourself_or_staff(): void
    {
        $this->report($this->reporter, ['type' => 'user', 'id' => $this->author->id, 'reason' => 'harassment'])->assertCreated();
        $this->assertSame($this->author->id, Report::query()->sole()->reported_user_id);

        $this->report($this->reporter, ['type' => 'user', 'id' => $this->reporter->id, 'reason' => 'spam'])->assertNotFound();

        $staff = $this->member(['user_type' => 'supervisor']);
        $this->report($this->reporter, ['type' => 'user', 'id' => $staff->id, 'reason' => 'spam'])->assertNotFound();
    }

    public function test_an_item_without_an_owner_can_be_reported(): void
    {
        $item = ReportTestItem::make($this->author->id);

        $this->report($this->reporter, ['type' => 'plain_item', 'id' => $item->id, 'reason' => 'other'])->assertCreated();
        $this->assertNull(Report::query()->sole()->reported_user_id);
    }

    public function test_the_reason_must_be_one_of_the_list_and_the_note_is_limited(): void
    {
        $item = ReportTestItem::make($this->author->id);

        $this->report($this->reporter, ['type' => 'test_item', 'id' => $item->id, 'reason' => 'because'])->assertStatus(422);
        $this->report($this->reporter, ['type' => 'test_item', 'id' => $item->id, 'reason' => 'spam', 'note' => str_repeat('a', 1001)])->assertStatus(422);
        $this->report(null, ['type' => 'test_item', 'id' => $item->id, 'reason' => 'spam'])->assertUnauthorized();
    }

    public function test_the_limit_per_day_counts_new_reports_only(): void
    {
        config(['reports.limit_per_day' => 2]);
        $items = array_map(fn () => ReportTestItem::make($this->author->id), [1, 2, 3]);

        $this->report($this->reporter, ['type' => 'test_item', 'id' => $items[0]->id, 'reason' => 'spam'])->assertCreated();
        $this->report($this->reporter, ['type' => 'test_item', 'id' => $items[1]->id, 'reason' => 'spam'])->assertCreated();
        // The same item again is not a new report and is not refused.
        $this->report($this->reporter, ['type' => 'test_item', 'id' => $items[1]->id, 'reason' => 'spam'])->assertOk();
        $this->report($this->reporter, ['type' => 'test_item', 'id' => $items[2]->id, 'reason' => 'spam'])->assertStatus(429);

        $this->travel(25)->hours();
        $this->report($this->reporter, ['type' => 'test_item', 'id' => $items[2]->id, 'reason' => 'spam'])->assertCreated();
    }

    public function test_the_reasons_and_types_are_listed_and_a_project_adds_its_own(): void
    {
        config(['reports.extra_reasons' => ['counterfeit' => ['en' => 'Counterfeit', 'ar' => 'منتج مقلد']]]);

        $codes = collect($this->api('GET', '/client/reports/reasons', $this->reporter)->assertOk()->json('data.reasons'))->pluck('code')->all();
        $this->assertSame(['spam', 'inappropriate', 'abusive', 'harassment', 'misleading', 'other', 'counterfeit'], $codes);

        $this->api('GET', '/client/reports/reasons', $this->reporter, [], ['Accept-Language' => 'ar'])->assertJsonPath('data.reasons.6.label', 'منتج مقلد');
        $this->api('GET', '/client/reports/reasons', $this->reporter)->assertJsonPath('data.types', ReportTargets::aliases());

        $item = ReportTestItem::make($this->author->id);
        $this->report($this->reporter, ['type' => 'test_item', 'id' => $item->id, 'reason' => 'counterfeit'])->assertCreated();
    }

    public function test_the_registry_refuses_a_second_class_under_a_taken_alias_and_a_bad_alias(): void
    {
        $this->expectException(LogicException::class);
        ReportTargets::register(new TestReportTarget('plain_item'));
    }

    public function test_a_bad_alias_is_refused(): void
    {
        $this->expectException(LogicException::class);
        ReportTargets::register(new TestReportTarget('Bad Alias'));
    }
}

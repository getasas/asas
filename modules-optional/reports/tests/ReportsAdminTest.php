<?php

declare(strict_types=1);

namespace Modules\Reports\Tests;

use App\Models\User;
use App\Support\Modules\AccountEraser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Reports\Models\Report;
use Modules\Reports\Support\ReportTargets;
use Modules\Reports\Testing\ReportsHelpers;
use Modules\Reports\Testing\ReportTestItem;
use Modules\Reports\Testing\TestPlainTarget;
use Modules\Reports\Testing\TestReportTarget;
use Tests\TestCase;

/** The admin queue, the decision, hiding and restoring through the target's owner, the auto-hide option. */
final class ReportsAdminTest extends TestCase
{
    use RefreshDatabase, ReportsHelpers;

    private User $admin;

    private User $author;

    protected function setUp(): void
    {
        parent::setUp();

        $this->requiresAdmin();
        $this->seed();
        ReportTestItem::ensureTable();
        $this->isolateTargets(new TestReportTarget, new TestPlainTarget);

        $this->admin  = $this->staff(['admin.reports.index', 'admin.reports.show', 'admin.reports.decide', 'admin.reports.restore-content']);
        $this->author = $this->member(['full_name' => 'Author']);
    }

    protected function tearDown(): void
    {
        $this->restoreTargets();

        parent::tearDown();
    }

    private function file(User $by, ReportTestItem $item, string $reason = 'spam', string $type = 'test_item'): int
    {
        return (int) $this->api('POST', '/client/reports', $by, ['type' => $type, 'id' => $item->id, 'reason' => $reason])->json('data.id');
    }

    public function test_the_queue_lists_reports_with_filters(): void
    {
        $a   = ReportTestItem::make($this->author->id);
        $b   = ReportTestItem::make($this->author->id);
        $one = $this->member();

        $this->file($one, $a, 'spam');
        $this->file($one, $b, 'abusive');
        $this->file($this->member(), $b, 'spam');

        $this->api('GET', '/admin/reports', $this->admin)->assertOk()->assertJsonCount(3, 'data.items')->assertJsonPath('data.meta.total', 3);
        $this->api('GET', '/admin/reports?reason=abusive', $this->admin)->assertJsonCount(1, 'data.items');
        $this->api('GET', "/admin/reports?target_type=test_item&target_id={$b->id}", $this->admin)->assertJsonCount(2, 'data.items');
        $this->api('GET', "/admin/reports?reporter_id={$one->id}", $this->admin)->assertJsonCount(2, 'data.items');
        $this->api('GET', "/admin/reports?reported_user_id={$this->author->id}&status=open", $this->admin)->assertJsonCount(3, 'data.items');
        $this->api('GET', '/admin/reports?status=actioned', $this->admin)->assertJsonCount(0, 'data.items');
        $this->api('GET', '/admin/reports?status=nope', $this->admin)->assertStatus(422);
    }

    public function test_the_queue_needs_its_permission_and_a_user_is_refused(): void
    {
        $this->api('GET', '/admin/reports', $this->member())->assertForbidden();
        $this->api('GET', '/admin/reports', $this->staff([]))->assertForbidden();
        $this->api('GET', '/admin/reports', null)->assertUnauthorized();
    }

    public function test_the_detail_shows_the_content_as_it_is_now_and_as_it_was(): void
    {
        $item = ReportTestItem::make($this->author->id, 'first text');
        $id   = $this->file($this->member(), $item);
        $item->forceFill(['body' => 'edited text'])->save();

        $this->api('GET', "/admin/reports/{$id}", $this->admin)->assertOk()
            ->assertJsonPath('data.target.snapshot.body', 'first text')
            ->assertJsonPath('data.current.body', 'edited text')
            ->assertJsonPath('data.available', true)
            ->assertJsonPath('data.target.can_hide', true)
            ->assertJsonPath('data.open_on_this_item', 1)
            ->assertJsonPath('data.reported_user.name', 'Author');

        $this->api('GET', '/admin/reports/9999', $this->admin)->assertNotFound();
    }

    public function test_an_admin_still_sees_a_report_whose_item_is_hidden_deleted_or_whose_type_is_gone(): void
    {
        $hidden = ReportTestItem::make($this->author->id);
        $gone   = ReportTestItem::make($this->author->id);
        $idA    = $this->file($this->member(), $hidden);
        $idB    = $this->file($this->member(), $gone);

        $hidden->forceFill(['hidden_at' => now()])->save();
        $this->api('GET', "/admin/reports/{$idA}", $this->admin)->assertOk()->assertJsonPath('data.available', true)->assertJsonPath('data.current.body', 'text');

        $gone->delete();
        $this->api('GET', "/admin/reports/{$idB}", $this->admin)->assertOk()->assertJsonPath('data.available', false)->assertJsonPath('data.current', null)->assertJsonPath('data.target.label', 'Item #'.$gone->id);

        ReportTargets::forget('test_item');
        $this->api('GET', "/admin/reports/{$idA}", $this->admin)->assertOk()->assertJsonPath('data.available', false)->assertJsonPath('data.target.registered', false);
        $this->api('GET', '/admin/reports', $this->admin)->assertOk()->assertJsonCount(2, 'data.items');
    }

    public function test_dismissing_records_who_and_when_and_decides_every_open_report_on_the_item(): void
    {
        $item = ReportTestItem::make($this->author->id);
        $id   = $this->file($this->member(), $item);
        $this->file($this->member(), $item, 'abusive');

        $this->api('POST', "/admin/reports/{$id}/decision", $this->admin, ['decision' => 'dismissed', 'note' => 'fine text'])
            ->assertOk()->assertJsonPath('data.status', 'dismissed')->assertJsonPath('data.decision.note', 'fine text')->assertJsonPath('data.decision.by.id', $this->admin->id);

        $this->assertSame(2, Report::query()->where('status', 'dismissed')->where('decided_by', $this->admin->id)->whereNotNull('decided_at')->whereNull('open_key')->count());
        $this->assertNull($item->refresh()->hidden_at);

        // Once decided, the same person can report the item again.
        $this->file(Report::query()->first()->reporter, $item);
        $this->assertSame(1, Report::query()->where('status', 'open')->count());

        $this->api('POST', "/admin/reports/{$id}/decision", $this->admin, ['decision' => 'dismissed'])->assertStatus(409);
        $this->api('POST', "/admin/reports/{$id}/decision", $this->admin, ['decision' => 'maybe'])->assertStatus(422);
    }

    public function test_action_taken_hides_the_content_through_the_owner(): void
    {
        $item = ReportTestItem::make($this->author->id);
        $id   = $this->file($this->member(), $item);

        $this->api('POST', "/admin/reports/{$id}/decision", $this->admin, ['decision' => 'actioned', 'note' => 'removed'])
            ->assertOk()->assertJsonPath('data.status', 'actioned')->assertJsonPath('data.target.hidden', true);

        $this->assertNotNull($item->refresh()->hidden_at);
        $this->assertSame(['hide:'.$item->id.':'.$this->admin->id], TestReportTarget::$calls);

        // The admin brings it back later.
        $this->api('POST', "/admin/reports/{$id}/restore-content", $this->admin)->assertOk()->assertJsonPath('data.target.hidden', false);
        $this->assertNull($item->refresh()->hidden_at);
        $this->api('POST', "/admin/reports/{$id}/restore-content", $this->admin)->assertStatus(422);
    }

    public function test_action_taken_on_an_item_that_is_gone_is_recorded_unless_hiding_is_asked_for(): void
    {
        $gone = ReportTestItem::make($this->author->id);
        $id   = $this->file($this->member(), $gone);
        $gone->delete();

        $this->api('POST', "/admin/reports/{$id}/decision", $this->admin, ['decision' => 'actioned', 'hide_content' => true])->assertStatus(422);
        $this->assertSame('open', Report::query()->findOrFail($id)->status);

        $this->api('POST', "/admin/reports/{$id}/decision", $this->admin, ['decision' => 'actioned', 'note' => 'already deleted'])
            ->assertOk()->assertJsonPath('data.status', 'actioned');
        $this->assertNull(Report::query()->findOrFail($id)->content_hidden_at);
        $this->assertSame([], TestReportTarget::$calls);
    }

    public function test_action_taken_without_hiding_leaves_the_content(): void
    {
        $item = ReportTestItem::make($this->author->id);
        $id   = $this->file($this->member(), $item);

        $this->api('POST', "/admin/reports/{$id}/decision", $this->admin, ['decision' => 'actioned', 'hide_content' => false])->assertOk()->assertJsonPath('data.target.hidden', false);
        $this->assertNull($item->refresh()->hidden_at);
        $this->assertSame([], TestReportTarget::$calls);
    }

    public function test_a_target_that_cannot_hide_is_only_decided_and_asking_to_hide_is_refused(): void
    {
        $item = ReportTestItem::make($this->author->id);
        $id   = $this->file($this->member(), $item, 'spam', 'plain_item');

        $this->api('GET', "/admin/reports/{$id}", $this->admin)->assertJsonPath('data.target.can_hide', false)->assertJsonPath('data.current', null);
        $this->api('POST', "/admin/reports/{$id}/decision", $this->admin, ['decision' => 'actioned', 'hide_content' => true])->assertStatus(422);
        $this->assertSame('open', Report::query()->sole()->status);

        $this->api('POST', "/admin/reports/{$id}/decision", $this->admin, ['decision' => 'actioned'])->assertOk()->assertJsonPath('data.status', 'actioned');
    }

    public function test_when_the_hide_fails_nothing_is_recorded(): void
    {
        $this->useTargets(new TestReportTarget('test_item', failHide: true));
        $item = ReportTestItem::make($this->author->id);
        $id   = $this->file($this->member(), $item);

        $this->withoutExceptionHandling();
        try {
            $this->api('POST', "/admin/reports/{$id}/decision", $this->admin, ['decision' => 'actioned']);
            $this->fail('the hide should have thrown');
        } catch (\RuntimeException $e) {
            $this->assertSame('hide failed', $e->getMessage());
        }

        $row = Report::query()->sole();
        $this->assertSame('open', $row->status);
        $this->assertNull($row->decided_by);
        $this->assertNotNull($row->open_key);
    }

    public function test_the_auto_hide_option_hides_after_enough_different_people_and_a_dismissal_brings_it_back(): void
    {
        config(['reports.auto_hide_after' => '3']);
        $item = ReportTestItem::make($this->author->id);
        $ids  = [];

        $ids[] = $this->file($this->member(), $item);
        $ids[] = $this->file($this->member(), $item);
        $this->assertNull($item->refresh()->hidden_at);

        // The same person twice is one person.
        $this->file(Report::query()->first()->reporter, $item);
        $this->assertNull($item->refresh()->hidden_at);

        $ids[] = $this->file($this->member(), $item);
        $this->assertNotNull($item->refresh()->hidden_at);
        $this->assertSame(['hide:'.$item->id.':auto'], TestReportTarget::$calls);
        $this->assertSame(3, Report::query()->where('auto_hidden', true)->count());

        $this->api('POST', "/admin/reports/{$ids[0]}/decision", $this->admin, ['decision' => 'dismissed'])->assertOk()->assertJsonPath('data.target.hidden', false);
        $this->assertNull($item->refresh()->hidden_at);
        $this->assertSame(0, Report::query()->whereNotNull('content_hidden_at')->count());
    }

    public function test_an_actioned_decision_keeps_what_was_auto_hidden_hidden(): void
    {
        config(['reports.auto_hide_after' => '3']);
        $item = ReportTestItem::make($this->author->id);
        $id   = $this->file($this->member(), $item);
        $this->file($this->member(), $item);
        $this->file($this->member(), $item);

        $this->api('POST', "/admin/reports/{$id}/decision", $this->admin, ['decision' => 'actioned'])->assertOk()->assertJsonPath('data.target.hidden', true);
        $this->assertNotNull($item->refresh()->hidden_at);
        $this->assertSame(1, count(TestReportTarget::$calls), 'hidden once, not twice');
        $this->assertSame(0, Report::query()->where('auto_hidden', true)->count());
    }

    public function test_the_default_never_hides_by_itself(): void
    {
        $item = ReportTestItem::make($this->author->id);

        for ($i = 0; $i < 12; $i++) {
            $this->file($this->member(), $item);
        }

        $this->assertNull($item->refresh()->hidden_at);
        $this->assertSame([], TestReportTarget::$calls);
    }

    public function test_account_deletion_keeps_the_reason_and_clears_what_is_personal(): void
    {
        $item     = ReportTestItem::make($this->author->id, 'private words');
        $reporter = $this->member();
        $this->api('POST', '/client/reports', $reporter, ['type' => 'test_item', 'id' => $item->id, 'reason' => 'abusive', 'note' => 'about him']);
        $this->api('POST', '/client/reports', $reporter, ['type' => 'user', 'id' => $this->author->id, 'reason' => 'spam']);

        $this->assertTrue(AccountEraser::has('reports'));
        AccountEraser::run($this->author);

        $row = Report::query()->where('target_type', 'test_item')->sole();
        $this->assertNull($row->snapshot);
        $this->assertNull($row->target_label);
        $this->assertSame('abusive', $row->reason);
        $this->assertNull(Report::query()->where('target_type', 'user')->sole()->snapshot);

        AccountEraser::run($reporter);
        $this->assertSame(2, Report::query()->count());
        $this->assertSame(0, Report::query()->whereNotNull('reporter_id')->count());
        $this->assertSame(0, Report::query()->whereNotNull('note')->count());
    }
}

<?php

declare(strict_types=1);

namespace Modules\Approvals\Tests;

use App\Support\Testing\FixtureTable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use InvalidArgumentException;
use LogicException;
use Modules\Approvals\Approvals;
use Modules\Approvals\Concerns\RequiresApproval;
use Modules\Approvals\Contracts\Approvable;
use Modules\Approvals\Events\ApprovalDecided;
use Modules\Approvals\Events\ApprovalSubmitted;
use Modules\Approvals\Exceptions\AlreadyDecided;
use Modules\Approvals\Exceptions\ApprovalPending;
use Modules\Approvals\Exceptions\StaleApproval;
use Modules\Approvals\Models\ApprovalRequest;
use Tests\TestCase;

final class ApprovalsTest extends TestCase
{
    use RefreshDatabase;

    private Approvals $approvals;

    private ApprovalTestItem $item;

    protected function setUp(): void
    {
        parent::setUp();

        FixtureTable::ensure('approval_test_items', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedInteger('price');
            $table->string('secret')->nullable();
        });

        Relation::morphMap(['approval_test_item' => ApprovalTestItem::class]);

        $this->approvals = app(Approvals::class);
        $this->item      = ApprovalTestItem::query()->forceCreate(['name' => 'Old name', 'price' => 100]);
    }

    public function test_submit_stores_the_proposal_and_leaves_the_live_record_alone(): void
    {
        Event::fake([ApprovalSubmitted::class]);

        $request = $this->approvals->submit($this->item, ['name' => 'New name', 'price' => 150]);

        $this->assertSame(ApprovalRequest::PENDING, $request->status);
        $this->assertSame('approval_test_item', $request->approvable_type);
        $this->assertSame(['name' => 'New name', 'price' => 150], $request->proposed);
        $this->assertSame('Old name', $this->item->fresh()->name);
        $this->assertTrue($this->item->pendingApproval()->exists());
        Event::assertDispatched(ApprovalSubmitted::class);
    }

    public function test_approve_applies_the_values_to_the_live_record(): void
    {
        Event::fake([ApprovalDecided::class]);
        $request = $this->approvals->submit($this->item, ['name' => 'New name', 'price' => 150]);

        $decided = $this->approvals->approve($request, $this->item);

        $this->assertSame(ApprovalRequest::APPROVED, $decided->status);
        $this->assertNotNull($decided->decided_at);
        $this->assertNull($decided->pending_key);
        $this->assertSame(['New name', 150], [$this->item->fresh()->name, (int) $this->item->fresh()->price]);
        Event::assertDispatched(ApprovalDecided::class, fn ($e) => $e->request->status === ApprovalRequest::APPROVED);
    }

    public function test_reject_leaves_the_live_record_unchanged_and_keeps_the_reason(): void
    {
        $request = $this->approvals->submit($this->item, ['name' => 'Bad name', 'price' => 1]);

        $decided = $this->approvals->reject($request, 'The name breaks the rules', ['name']);

        $this->assertSame(ApprovalRequest::REJECTED, $decided->status);
        $this->assertSame('The name breaks the rules', $decided->reason);
        $this->assertSame(['name'], $decided->rejected_fields);
        $this->assertSame(['Old name', 100], [$this->item->fresh()->name, (int) $this->item->fresh()->price]);
    }

    public function test_one_pending_request_per_record_and_a_new_one_after_a_decision(): void
    {
        $first = $this->approvals->submit($this->item, ['name' => 'A']);

        try {
            $this->approvals->submit($this->item, ['name' => 'B']);
            $this->fail('second pending request accepted');
        } catch (ApprovalPending) {
            $this->addToAssertionCount(1);
        }

        $this->approvals->reject($first, 'no');
        $second = $this->approvals->submit($this->item, ['name' => 'B']);

        $this->assertTrue($second->isPending());
        $this->assertSame(2, ApprovalRequest::query()->count());
    }

    public function test_a_request_is_decided_once(): void
    {
        $request = $this->approvals->submit($this->item, ['name' => 'A']);
        $this->approvals->approve($request);

        $this->expectException(AlreadyDecided::class);
        $this->approvals->reject($request, 'too late');
    }

    public function test_only_approvable_fields_can_be_proposed(): void
    {
        foreach ([['secret' => 'x'], []] as $values) {
            try {
                $this->approvals->submit($this->item, $values);
                $this->fail('accepted '.json_encode($values));
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(0, ApprovalRequest::query()->count());
    }

    public function test_a_rejection_needs_a_reason_and_known_fields(): void
    {
        $request = $this->approvals->submit($this->item, ['name' => 'A']);

        foreach ([['  ', []], ['why', ['price']]] as [$reason, $fields]) {
            try {
                $this->approvals->reject($request, $reason, $fields);
                $this->fail('rejection accepted');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertTrue($request->fresh()->isPending());
    }

    public function test_approving_after_the_live_record_changed_is_refused(): void
    {
        $request = $this->approvals->submit($this->item, ['name' => 'Proposed']);
        $this->item->forceFill(['name' => 'Changed meanwhile'])->save();

        try {
            $this->approvals->approve($request);
            $this->fail('stale approval applied');
        } catch (StaleApproval $e) {
            $this->assertSame(['fields' => ['name']], $e->context);
        }

        $this->assertSame('Changed meanwhile', $this->item->fresh()->name);
        $this->assertTrue($request->fresh()->isPending());
    }

    public function test_events_wait_for_the_callers_commit_and_are_dropped_on_its_rollback(): void
    {
        $seen = [];
        Event::listen(ApprovalSubmitted::class, function () use (&$seen) {
            $seen[] = 'submitted';
        });
        Event::listen(ApprovalDecided::class, function () use (&$seen) {
            $seen[] = 'decided';
        });

        try {
            DB::transaction(function () use (&$seen) {
                $this->approvals->approve($this->approvals->submit($this->item, ['name' => 'Rolled back']));
                $this->assertSame([], $seen, 'not dispatched inside the caller\'s transaction');

                throw new LogicException('outer failure');
            });
        } catch (LogicException) {
            // expected
        }

        $this->assertSame([], $seen, 'no events for a rolled back request');
        $this->assertSame('Old name', $this->item->fresh()->name);
        $this->assertSame(0, ApprovalRequest::query()->count());

        DB::transaction(fn () => $this->approvals->approve($this->approvals->submit($this->item, ['name' => 'Kept'])));

        $this->assertSame(['submitted', 'decided'], $seen);
    }
}

/** Test fixture: a record whose name and price changes need approval. */
final class ApprovalTestItem extends Model implements Approvable
{
    use RequiresApproval;

    public $timestamps = false;

    protected $table = 'approval_test_items';

    protected $guarded = ['*'];

    public function approvableFields(): array
    {
        return ['name', 'price'];
    }
}

<?php

declare(strict_types=1);

namespace Modules\Reports\Tests;

use App\Models\User;
use App\Support\Modules\AccountEraser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Reports\Blocks;
use Modules\Reports\Models\UserBlock;
use Modules\Reports\Testing\ReportsHelpers;
use Tests\TestCase;

/** Blocking: block, unblock, list, and the one small question other modules ask. */
final class BlocksTest extends TestCase
{
    use RefreshDatabase, ReportsHelpers;

    private User $me;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->requiresIdentity();
        $this->me    = $this->member(['full_name' => 'Me']);
        $this->other = $this->member(['full_name' => 'Other Person']);
    }

    public function test_a_user_blocks_lists_and_unblocks_another(): void
    {
        $this->api('PUT', "/client/blocks/{$this->other->id}", $this->me)->assertOk()->assertJsonPath('data.user_id', $this->other->id)->assertJsonPath('data.blocked', true)->assertJsonCount(2, 'data');
        $this->api('PUT', "/client/blocks/{$this->other->id}", $this->me)->assertOk();
        $this->assertSame(1, UserBlock::query()->count());

        $this->api('GET', '/client/blocks', $this->me)->assertOk()->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.user.first_name', 'Other')->assertJsonMissingPath('data.items.0.user.name')->assertJsonMissingPath('data.items.0.user.email');
        // The blocked person's own list is empty: the block is not shown to them.
        $this->api('GET', '/client/blocks', $this->other)->assertJsonCount(0, 'data.items');

        $this->api('DELETE', "/client/blocks/{$this->other->id}", $this->me)->assertOk();
        $this->api('DELETE', "/client/blocks/{$this->other->id}", $this->me)->assertOk();
        $this->assertSame(0, UserBlock::query()->count());
    }

    public function test_blocking_yourself_a_missing_user_an_inactive_user_or_staff_is_refused(): void
    {
        $this->api('PUT', "/client/blocks/{$this->me->id}", $this->me)->assertStatus(422)->assertJsonPath('message', 'You cannot block yourself.');
        $this->api('PUT', '/client/blocks/99999', $this->me)->assertNotFound();
        $this->api('PUT', '/client/blocks/'.$this->member(['is_active' => false])->id, $this->me)->assertNotFound();
        $this->api('PUT', '/client/blocks/'.$this->member(['user_type' => 'supervisor'])->id, $this->me)->assertNotFound();
        $this->api('PUT', "/client/blocks/{$this->other->id}", null)->assertUnauthorized();
    }

    public function test_new_blocks_have_a_daily_limit_that_unblocking_does_not_reset(): void
    {
        config(['reports.blocks_per_day' => 2]);
        [$a, $b, $c] = [$this->member(), $this->member(), $this->member()];

        $this->api('PUT', "/client/blocks/{$a->id}", $this->me)->assertOk();
        $this->api('PUT', "/client/blocks/{$b->id}", $this->me)->assertOk();
        $this->api('PUT', "/client/blocks/{$a->id}", $this->me)->assertOk(); // already blocked: not a new block

        $this->api('DELETE', "/client/blocks/{$a->id}", $this->me)->assertOk();
        $this->api('PUT', "/client/blocks/{$c->id}", $this->me)->assertStatus(429);
        $this->api('PUT', "/client/blocks/{$a->id}", $this->me)->assertStatus(429);
        $this->assertSame(1, UserBlock::query()->where('blocker_id', $this->me->id)->count());

        // Another person has their own count, and tomorrow the count starts again.
        $this->api('PUT', "/client/blocks/{$c->id}", $this->other)->assertOk();
        $this->travel(1)->day();
        $this->api('PUT', "/client/blocks/{$c->id}", $this->me)->assertOk();
    }

    public function test_staff_and_a_missing_id_look_the_same(): void
    {
        $staff = $this->member(['user_type' => 'supervisor']);

        $a = $this->api('PUT', "/client/blocks/{$staff->id}", $this->me)->assertNotFound();
        $b = $this->api('PUT', '/client/blocks/99999', $this->me)->assertNotFound();
        $this->assertSame($a->json('message'), $b->json('message'));
        $this->assertSame($a->json('data.error_code'), $b->json('data.error_code'));
        $this->assertSame(0, UserBlock::query()->count());
    }

    public function test_the_service_answers_both_ways(): void
    {
        $this->assertFalse(Blocks::between($this->me->id, $this->other->id));

        $this->api('PUT', "/client/blocks/{$this->other->id}", $this->me)->assertOk();

        $this->assertTrue(Blocks::between($this->me->id, $this->other->id));
        $this->assertTrue(Blocks::between($this->other->id, $this->me->id));
        $this->assertFalse(Blocks::between($this->me->id, $this->member()->id));
        $this->assertFalse(Blocks::between($this->me->id, $this->me->id));

        $third = $this->member();
        $this->api('PUT', "/client/blocks/{$this->me->id}", $third)->assertOk();
        $this->assertEqualsCanonicalizing([$this->other->id, $third->id], Blocks::among($this->me->id, [$this->other->id, $third->id, 999]));
        $this->assertSame([], Blocks::among($this->me->id, []));
    }

    public function test_account_deletion_removes_blocks_in_both_directions(): void
    {
        $this->api('PUT', "/client/blocks/{$this->other->id}", $this->me)->assertOk();
        $this->api('PUT', "/client/blocks/{$this->me->id}", $this->other)->assertOk();
        $third = $this->member();
        $this->api('PUT', "/client/blocks/{$third->id}", $this->other)->assertOk();

        AccountEraser::run($this->me);

        $this->assertSame(1, UserBlock::query()->count());
        $this->assertFalse(Blocks::between($this->me->id, $this->other->id));
    }

    public function test_messages_follow_the_header(): void
    {
        $ar = ['Accept-Language' => 'ar'];

        $this->api('PUT', "/client/blocks/{$this->other->id}", $this->me, [], $ar)->assertJsonPath('message', 'تم حظر المستخدم.');
        $this->api('DELETE', "/client/blocks/{$this->other->id}", $this->me, [], $ar)->assertJsonPath('message', 'تم إلغاء حظر المستخدم.');
        $this->api('PUT', "/client/blocks/{$this->me->id}", $this->me, [], $ar)->assertStatus(422)->assertJsonPath('message', 'لا يمكنك حظر نفسك.');
    }
}

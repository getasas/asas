<?php

declare(strict_types=1);

namespace Modules\Reports\Services;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Reports\Exceptions\ReportException;
use Modules\Reports\Models\UserBlock;

/** A user blocks and unblocks another and lists who they blocked. Other modules ask through the `Blocks` helper. */
class BlockService
{
    /** Blocking twice is fine. Only an active user who is not staff can be blocked; anyone else is the same 404 as a user that does not exist. */
    public function block(User $user, int $targetId): UserBlock
    {
        if ($targetId === (int) $user->getKey()) {
            throw ReportException::blockSelf();
        }

        $target = User::query()->whereKey($targetId)->where('is_active', true)->first();

        if ($target === null || $target->isAdminAccount()) {
            throw ReportException::targetNotFound();
        }

        $existing = fn () => UserBlock::query()->where('blocker_id', $user->getKey())->where('blocked_id', $targetId)->first();

        if ($block = $existing()) {
            return $block;
        }

        $this->assertUnderLimit($user);

        try {
            return DB::transaction(function () use ($user, $targetId): UserBlock {
                $block = new UserBlock;
                $block->forceFill(['blocker_id' => $user->getKey(), 'blocked_id' => $targetId])->save();
                DB::table('user_block_log')->insert(['blocker_id' => $user->getKey(), 'created_at' => now()]);

                return $block;
            });
        } catch (UniqueConstraintViolationException) {
            // Two requests together: the other one made the block.
            return $existing() ?? throw ReportException::targetNotFound();
        }
    }

    /** The limit counts every block made today, also the ones lifted since. */
    private function assertUnderLimit(User $user): void
    {
        $made = DB::table('user_block_log')->where('blocker_id', $user->getKey())->where('created_at', '>=', now()->startOfDay())->count();

        if ($made >= (int) config('reports.blocks_per_day', 30)) {
            throw ReportException::tooManyBlocks();
        }
    }

    /** Always succeeds. */
    public function unblock(User $user, int $targetId): void
    {
        UserBlock::query()->where('blocker_id', $user->getKey())->where('blocked_id', $targetId)->delete();
    }

    public function page(User $user, int $perPage): LengthAwarePaginator
    {
        return UserBlock::query()->with('blocked')->where('blocker_id', $user->getKey())->orderByDesc('id')->paginate($perPage);
    }

    /** Is there a block between these two users, in either direction? */
    public function between(int $a, int $b): bool
    {
        return $a !== $b && UserBlock::query()
            ->where(fn ($q) => $q->where('blocker_id', $a)->where('blocked_id', $b))
            ->orWhere(fn ($q) => $q->where('blocker_id', $b)->where('blocked_id', $a))
            ->exists();
    }

    /**
     * Of these users, the ones with a block to or from this user.
     *
     * @param  list<int>  $others
     * @return list<int>
     */
    public function blockedAmong(int $userId, array $others): array
    {
        if ($others === []) {
            return [];
        }

        $to   = UserBlock::query()->where('blocker_id', $userId)->whereIn('blocked_id', $others)->pluck('blocked_id');
        $from = UserBlock::query()->where('blocked_id', $userId)->whereIn('blocker_id', $others)->pluck('blocker_id');

        return $to->merge($from)->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /** Account deletion: blocks in both directions go with the account. */
    public function eraseUser(User $user): void
    {
        UserBlock::query()->where('blocker_id', $user->getKey())->orWhere('blocked_id', $user->getKey())->delete();
        DB::table('user_block_log')->where('blocker_id', $user->getKey())->delete();
    }
}

<?php

declare(strict_types=1);

namespace Modules\Reviews\Services;

use Closure;
use Illuminate\Support\Facades\DB;
use Modules\Reviews\Models\Review;
use Modules\Reviews\Models\ReviewAggregate;
use Modules\Reviews\Models\ReviewCriterion;

/**
 * The stored averages of the published reviews of one reviewed model. Every write to a review goes through
 * within(): the aggregate rows are locked (in a fixed order), the write runs, then count and sum are RECOMPUTED
 * from the published rows, never incremented, so a missed path or a crash cannot leave a drifted number behind.
 *
 * MySQL notes (council 2026-12-09-reviews-design):
 *  - the rows are created with insertOrIgnore OUTSIDE the transaction: a duplicate-key insert takes a shared lock on
 *    the existing row, and two writers holding it while both wait for the exclusive lock would deadlock;
 *  - the first statement inside the transaction is the locking read (it does not open the snapshot), so the
 *    recompute that follows sees every review committed by a writer that held the lock before us;
 *  - rows are locked in criterion-id order; criterion 0 is the overall (never NULL, a unique index treats NULLs as distinct);
 *  - sqlite ignores row locks: only the MySQL race test proves this.
 */
class Aggregator
{
    /** Runs $work (which writes reviews of this target) under the target's aggregate locks and refreshes the averages. */
    public function within(string $type, int $id, Closure $work): mixed
    {
        $criterionIds = [ReviewAggregate::OVERALL, ...ReviewCriterion::query()->orderBy('id')->pluck('id')->map(fn ($v) => (int) $v)->all()];

        $this->ensureRows($type, $id, $criterionIds);

        return DB::transaction(function () use ($type, $id, $criterionIds, $work) {
            ReviewAggregate::query()->where('reviewable_type', $type)->where('reviewable_id', $id)
                ->whereIn('criterion_id', $criterionIds)->orderBy('criterion_id')->lockForUpdate()->get();

            $result = $work();
            $this->recompute($type, $id);

            return $result;
        });
    }

    /** Rebuilds the averages of one target (or of every reviewed target when null). Returns how many targets were rebuilt. */
    public function rebuild(?string $type = null, ?int $id = null): int
    {
        $targets = Review::withTrashed()->select('reviewable_type', 'reviewable_id')->distinct()
            ->when($type !== null, fn ($q) => $q->where('reviewable_type', $type))
            ->when($id !== null, fn ($q) => $q->where('reviewable_id', $id))
            ->orderBy('reviewable_type')->orderBy('reviewable_id')->get();

        foreach ($targets as $target) {
            $this->within($target->reviewable_type, (int) $target->reviewable_id, fn () => null);
        }

        return $targets->count();
    }

    /**
     * The numbers the API shows, read from the stored rows (never recomputed per request).
     *
     * @return array{count: int, average: ?string, criteria: list<array{key: string, name: string, count: int, average: ?string}>}
     */
    public function summary(string $type, int $id): array
    {
        $rows     = ReviewAggregate::query()->where('reviewable_type', $type)->where('reviewable_id', $id)->get()->keyBy('criterion_id');
        $overall  = $rows->get(ReviewAggregate::OVERALL);
        $criteria = [];

        if (config('reviews.criteria') === 'multi') {
            foreach (ReviewCriterion::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get() as $criterion) {
                $row        = $rows->get($criterion->getKey());
                $criteria[] = ['key' => $criterion->key, 'name' => $criterion->name(), 'count' => (int) ($row?->reviews_count ?? 0), 'average' => self::fmt($row?->average)];
            }
        }

        return ['count' => (int) ($overall?->reviews_count ?? 0), 'average' => self::fmt($overall?->average), 'criteria' => $criteria];
    }

    /** A stored average as the API shows it: always two decimals (sqlite returns decimals as numbers, MySQL as strings). */
    private static function fmt(mixed $average): ?string
    {
        return $average === null ? null : number_format((float) $average, 2, '.', '');
    }

    /** @param  list<int>  $criterionIds */
    private function ensureRows(string $type, int $id, array $criterionIds): void
    {
        $now = now();

        // One statement per row, in id order: a multi-row INSERT IGNORE of the same keys from two writers deadlocks on MySQL
        // (the race test found it). Each statement commits by itself, outside any transaction of ours.
        $ids = array_values(array_unique($criterionIds));
        sort($ids);

        foreach ($ids as $criterion) {
            ReviewAggregate::query()->insertOrIgnore([[
                'reviewable_type' => $type, 'reviewable_id' => $id, 'criterion_id' => $criterion,
                'reviews_count'   => 0, 'stars_sum' => 0, 'average' => null, 'created_at' => $now, 'updated_at' => $now,
            ]]);
        }
    }

    private function recompute(string $type, int $id): void
    {
        $overall = DB::table('reviews')->where('reviewable_type', $type)->where('reviewable_id', $id)
            ->where('status', Review::PUBLISHED)->whereNull('deleted_at')
            ->selectRaw('count(*) as c, coalesce(sum(overall), 0) as s')->first();

        $perCriterion = DB::table('review_scores as sc')->join('reviews as r', 'r.id', '=', 'sc.review_id')
            ->where('r.reviewable_type', $type)->where('r.reviewable_id', $id)->where('r.status', Review::PUBLISHED)->whereNull('r.deleted_at')
            ->groupBy('sc.criterion_id')->selectRaw('sc.criterion_id as criterion_id, count(*) as c, sum(sc.stars) as s')->get()->keyBy('criterion_id');

        $figures = [ReviewAggregate::OVERALL => [(int) $overall->c, (float) $overall->s]];

        foreach ($perCriterion as $criterion => $row) {
            $figures[(int) $criterion] = [(int) $row->c, (float) $row->s];
        }

        $rows = ReviewAggregate::query()->where('reviewable_type', $type)->where('reviewable_id', $id)->get()->keyBy('criterion_id');

        foreach ($rows as $criterion => $row) {
            [$count, $sum] = $figures[(int) $criterion] ?? [0, 0.0];
            $this->write($row->getKey(), $count, $sum);
        }

        // A criterion created after the rows were ensured (its first score): add its row now.
        foreach (array_diff_key($figures, $rows->all()) as $criterion => [$count, $sum]) {
            $this->ensureRows($type, $id, [(int) $criterion]);
            $row = ReviewAggregate::query()->where('reviewable_type', $type)->where('reviewable_id', $id)->where('criterion_id', $criterion)->first();
            $this->write($row->getKey(), $count, $sum);
        }
    }

    private function write(int|string $rowId, int $count, float $sum): void
    {
        ReviewAggregate::query()->whereKey($rowId)->update([
            'reviews_count' => $count,
            'stars_sum'     => round($sum, 2),
            'average'       => $count > 0 ? round($sum / $count, 2) : null,
            'updated_at'    => now(),
        ]);
    }
}

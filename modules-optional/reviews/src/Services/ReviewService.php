<?php

declare(strict_types=1);

namespace Modules\Reviews\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\UniqueConstraintViolationException;
use Modules\Reviews\Exceptions\ReviewException;
use Modules\Reviews\Models\Review;
use Modules\Reviews\Models\ReviewCriterion;
use Modules\Reviews\Models\ReviewScore;
use Modules\Reviews\Support\ReviewSources;

/**
 * The rules of reviews, in one place. Every change to a review runs inside Aggregator::within(), so the stored
 * averages are refreshed under the target's locks. Only the first statements inside the callbacks are locking
 * reads (see Aggregator): re-read the review with lockForUpdate before changing it.
 */
class ReviewService
{
    public function __construct(private readonly Aggregator $aggregator) {}

    /**
     * Input: source_type + source_id (the reviewed model comes from the source) or reviewable_type + reviewable_id
     * (only for the types in config reviews.direct_types); stars (single mode) or scores [criterion key => stars]
     * (multi mode); comment.
     *
     * @param  array<string, mixed>  $input
     */
    public function create(User $author, array $input): Review
    {
        [$reviewableType, $reviewableId, $sourceType, $sourceId] = $this->target($author, $input);

        $scores  = $this->normalize($input);
        $comment = $this->comment($input['comment'] ?? null);
        $key     = $sourceType !== null
            ? "source:{$sourceType}:{$sourceId}:{$reviewableType}:{$reviewableId}"
            : "author:{$author->getKey()}:{$reviewableType}:{$reviewableId}";

        // A deleted review keeps its key on purpose: deleting and reviewing again would game the average.
        if (Review::withTrashed()->where('dedupe_key', $key)->exists()) {
            throw ReviewException::alreadyReviewed();
        }

        $pending = $this->moderation() === 'pending';

        try {
            return $this->aggregator->within($reviewableType, $reviewableId, function () use ($author, $reviewableType, $reviewableId, $sourceType, $sourceId, $scores, $comment, $key, $pending) {
                $review = new Review;
                $review->forceFill([
                    'reviewable_type' => $reviewableType, 'reviewable_id' => $reviewableId,
                    'source_type'     => $sourceType, 'source_id' => $sourceId,
                    'author_id'       => $author->getKey(), 'overall' => $scores['overall'], 'comment' => $comment,
                    'status'          => $pending ? Review::PENDING : Review::PUBLISHED,
                    'published_at'    => $pending ? null : now(),
                    'dedupe_key'      => $key,
                ])->save();

                $this->storeScores($review, $scores['scores']);

                return $review;
            });
        } catch (UniqueConstraintViolationException) {
            throw ReviewException::alreadyReviewed();
        }
    }

    /**
     * The author edits within `edit-hours`. A changed comment of a published review goes back to pending when moderation is pending.
     *
     * @param  array<string, mixed>  $input  stars or scores (optional, replace the ratings), comment (optional)
     */
    public function update(Review $review, array $input): Review
    {
        $hours = $this->editHours();

        if ($hours === 0 || $review->status === Review::HIDDEN || $review->created_at->copy()->addHours($hours)->isPast()) {
            throw ReviewException::editClosed();
        }

        $scores = array_key_exists('stars', $input) || array_key_exists('scores', $input) ? $this->normalize($input) : null;

        return $this->aggregator->within($review->reviewable_type, (int) $review->reviewable_id, function () use ($review, $input, $scores) {
            $fresh = Review::query()->lockForUpdate()->findOrFail($review->getKey());

            if ($fresh->status === Review::HIDDEN) {
                throw ReviewException::editClosed();
            }

            $changes = [];

            if (array_key_exists('comment', $input)) {
                $comment = $this->comment($input['comment']);

                if ($comment !== $fresh->comment) {
                    $changes['comment'] = $comment;

                    if ($this->moderation() === 'pending' && $fresh->status === Review::PUBLISHED) {
                        $changes['status'] = Review::PENDING;
                    }
                }
            }

            if ($scores !== null) {
                $changes['overall'] = $scores['overall'];
                ReviewScore::query()->where('review_id', $fresh->getKey())->delete();
                $this->storeScores($fresh, $scores['scores']);
            }

            $fresh->forceFill($changes)->save();

            return $fresh;
        });
    }

    /** The author deletes: a soft delete, the averages are refreshed and the dedupe key stays taken. */
    public function delete(Review $review): void
    {
        $this->aggregator->within($review->reviewable_type, (int) $review->reviewable_id, function () use ($review): void {
            Review::query()->lockForUpdate()->findOrFail($review->getKey())->delete();
        });
    }

    public function hide(Review $review, ?string $reason): Review
    {
        return $this->move($review, function (Review $fresh) use ($reason): void {
            if ($fresh->status === Review::HIDDEN) {
                throw ReviewException::illegalMove(__('This review is already hidden.'));
            }

            $fresh->forceFill(['status' => Review::HIDDEN, 'hidden_reason' => $reason])->save();
        });
    }

    /** A hidden review comes back: published, or pending when it was never published. */
    public function unhide(Review $review): Review
    {
        return $this->move($review, function (Review $fresh): void {
            if ($fresh->status !== Review::HIDDEN) {
                throw ReviewException::illegalMove(__('This review is not hidden.'));
            }

            $fresh->forceFill(['status' => $fresh->published_at === null ? Review::PENDING : Review::PUBLISHED, 'hidden_reason' => null])->save();
        });
    }

    public function approve(Review $review): Review
    {
        return $this->move($review, function (Review $fresh): void {
            if ($fresh->status !== Review::PENDING) {
                throw ReviewException::illegalMove(__('Only a pending review can be approved.'));
            }

            $fresh->forceFill(['status' => Review::PUBLISHED, 'published_at' => $fresh->published_at ?? now()])->save();
        });
    }

    /** The reviewed provider answers once. The reply cannot be edited; hiding the review hides it too. */
    public function reply(Review $review, string $text): Review
    {
        if ($review->status !== Review::PUBLISHED) {
            throw ReviewException::notPublished();
        }

        $done = Review::query()->whereKey($review->getKey())->where('status', Review::PUBLISHED)->whereNull('replied_at')
            ->update(['reply' => trim($text), 'replied_at' => now()]);

        if ($done === 0) {
            throw $review->fresh()?->replied_at !== null ? ReviewException::alreadyReplied() : ReviewException::notPublished();
        }

        return $review->refresh();
    }

    /** Account deletion: the stars stay in the averages, the comment (personal data) is cleared. */
    public function eraseAuthor(User $user): void
    {
        Review::withTrashed()->where('author_id', $user->getKey())->update(['comment' => null]);
    }

    /** @param  callable(Review): void  $change */
    private function move(Review $review, callable $change): Review
    {
        return $this->aggregator->within($review->reviewable_type, (int) $review->reviewable_id, function () use ($review, $change) {
            $fresh = Review::query()->lockForUpdate()->findOrFail($review->getKey());
            $change($fresh);

            return $fresh;
        });
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{0: string, 1: int, 2: ?string, 3: ?int} reviewable type, id, source type, id
     */
    private function target(User $author, array $input): array
    {
        $sourceType = $input['source_type'] ?? null;

        if ($sourceType !== null) {
            $source = ReviewSources::get((string) $sourceType)        ?? throw ReviewException::notReviewable();
            $found  = $source->find((int) ($input['source_id'] ?? 0)) ?? throw ReviewException::sourceNotFound();

            if ($found['author_id'] !== (int) $author->getKey()) {
                throw ReviewException::notYourSource();
            }

            if ($found['completed_at'] === null) {
                throw ReviewException::notCompleted();
            }

            $days = $this->windowDays();

            if ($days !== null && CarbonImmutable::instance($found['completed_at'])->addDays($days)->isPast()) {
                throw ReviewException::windowClosed($days);
            }

            return [$found['reviewable_type'], $found['reviewable_id'], $source->alias(), (int) $input['source_id']];
        }

        $type = (string) ($input['reviewable_type'] ?? '');

        if (! in_array($type, (array) config('reviews.direct_types', []), true)) {
            throw ReviewException::notReviewable();
        }

        $class = Relation::getMorphedModel($type);

        if ($class === null || ! $class::query()->whereKey((int) ($input['reviewable_id'] ?? 0))->exists()) {
            throw ReviewException::sourceNotFound();
        }

        return [$type, (int) $input['reviewable_id'], null, null];
    }

    /**
     * Single mode: `stars`. Multi mode: `scores` with exactly the active criteria. The overall of multi mode is the
     * average of the criterion stars with two decimals.
     *
     * @param  array<string, mixed>  $input
     * @return array{overall: string, scores: array<int, int>} scores by criterion id (empty in single mode)
     */
    private function normalize(array $input): array
    {
        if (config('reviews.criteria') !== 'multi') {
            return ['overall' => number_format($this->stars($input['stars'] ?? null), 2, '.', ''), 'scores' => []];
        }

        $criteria = ReviewCriterion::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();

        if ($criteria->isEmpty()) {
            throw ReviewException::noCriteria();
        }

        $given = is_array($input['scores'] ?? null) ? $input['scores'] : [];
        $keys  = $criteria->pluck('key')->all();

        if (array_diff(array_keys($given), $keys) !== [] || array_diff($keys, array_keys($given)) !== []) {
            throw ReviewException::invalidScores(__('Rate every criterion: :keys.', ['keys' => implode(', ', $keys)]));
        }

        $byId = [];

        foreach ($criteria as $criterion) {
            $byId[$criterion->getKey()] = $this->stars($given[$criterion->key]);
        }

        return ['overall' => number_format(array_sum($byId) / count($byId), 2, '.', ''), 'scores' => $byId];
    }

    private function stars(mixed $value): int
    {
        if (! is_int($value) && ! (is_string($value) && ctype_digit($value))) {
            throw ReviewException::invalidScores(__('Stars are a whole number from 1 to 5.'));
        }

        $stars = (int) $value;

        if ($stars < 1 || $stars > 5) {
            throw ReviewException::invalidScores(__('Stars are a whole number from 1 to 5.'));
        }

        return $stars;
    }

    /** @param  array<int, int>  $scores */
    private function storeScores(Review $review, array $scores): void
    {
        foreach ($scores as $criterionId => $stars) {
            (new ReviewScore)->forceFill(['review_id' => $review->getKey(), 'criterion_id' => $criterionId, 'stars' => $stars])->save();
        }
    }

    private function comment(mixed $value): ?string
    {
        $text = is_string($value) ? trim($value) : '';

        return $text === '' ? null : mb_substr($text, 0, (int) config('reviews.comment_max', 2000));
    }

    private function moderation(): string
    {
        return config('reviews.moderation') === 'pending' ? 'pending' : 'publish';
    }

    /** Days after completion in which a review may be written, null = no limit. */
    private function windowDays(): ?int
    {
        $value = (string) config('reviews.window_days', '30');

        return ctype_digit($value) && (int) $value > 0 ? (int) $value : null;
    }

    /** Hours of editing after creation, 0 = editing is off. */
    private function editHours(): int
    {
        $value = (string) config('reviews.edit_hours', '48');

        return ctype_digit($value) ? (int) $value : 0;
    }
}

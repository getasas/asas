<?php

declare(strict_types=1);

namespace Modules\Reviews\Support;

use Modules\Reviews\Models\Review;
use Modules\Reviews\Models\ReviewCriterion;

/**
 * How the API shows a review. `public` (guest list): the author's first name only, no status, the reply only
 * while published. `author` (my reviews): the status too. `admin`: the author, the status and the reason.
 */
final class Present
{
    public static function review(Review $review, string $audience = 'public'): array
    {
        $data = [
            'id'         => $review->getKey(),
            'reviewable' => ['type' => $review->reviewable_type, 'id' => (int) $review->reviewable_id],
            'overall'    => $review->overall === null ? null : number_format((float) $review->overall, 2, '.', ''),
            'scores'     => $review->relationLoaded('scores') ? $review->scores->map(fn ($s) => [
                'key' => $s->criterion?->key, 'name' => $s->criterion?->name(), 'stars' => (int) $s->stars,
            ])->all() : [],
            'comment'    => $review->comment,
            'author'     => ['name' => self::firstName($review->author?->full_name)],
            'reply'      => $review->replied_at === null ? null : ['text' => $review->reply, 'at' => $review->replied_at->toIso8601String()],
            'created_at' => $review->created_at?->toIso8601String(),
        ];

        if ($audience !== 'public') {
            $data['status'] = $review->status;
            $data['source'] = $review->source_type === null ? null : ['type' => $review->source_type, 'id' => (int) $review->source_id];
        }

        if ($audience === 'admin') {
            $data['author']        = ['id' => $review->author_id, 'name' => $review->author?->full_name];
            $data['hidden_reason'] = $review->hidden_reason;
            $data['deleted_at']    = $review->deleted_at?->toIso8601String();
        }

        return $data;
    }

    public static function criterion(ReviewCriterion $criterion, bool $admin = false): array
    {
        $data = ['key' => $criterion->key, 'name' => $criterion->name(), 'sort_order' => (int) $criterion->sort_order];

        return $admin ? $data + ['id' => $criterion->getKey(), 'name_ar' => $criterion->name_ar, 'name_en' => $criterion->name_en, 'is_active' => $criterion->is_active] : $data;
    }

    private static function firstName(?string $name): ?string
    {
        $name = trim((string) $name);

        return $name === '' ? null : explode(' ', $name)[0];
    }
}

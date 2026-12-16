<?php

declare(strict_types=1);

namespace Modules\Reports\Links;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Reports\Contracts\HidesContent;
use Modules\Reports\Contracts\PresentsReportedContent;
use Modules\Reports\Contracts\ReportTarget;
use Modules\Reports\Support\ReportTargets;
use Modules\Reviews\Models\Review;
use Modules\Reviews\Services\ReviewService;

/**
 * reports + reviews link: a published review (alias `review`, reviews') can be reported. Copied in only when both
 * modules are installed. Hiding goes through reviews' own hide, so the averages are recomputed by reviews itself.
 */
final class ReviewReportTarget implements HidesContent, PresentsReportedContent, ReportTarget
{
    public static function register(): void
    {
        ReportTargets::register(new self);
    }

    public function alias(): string
    {
        return 'review';
    }

    public function find(int $id): ?Model
    {
        return Review::withTrashed()->find($id);
    }

    public function visible(User $user): Builder
    {
        return Review::query()->where('status', Review::PUBLISHED);
    }

    public function label(Model $model): string
    {
        return __('Review #:id', ['id' => $model->getKey()]);
    }

    public function ownerId(Model $model): ?int
    {
        /** @var Review $model */
        return (int) $model->author_id;
    }

    public function content(Model $model): array
    {
        /** @var Review $model */
        return ['stars' => (float) $model->overall, 'comment' => $model->comment, 'status' => $model->status];
    }

    public function hide(Model $model, ?User $by, ?string $reason): void
    {
        /** @var Review $model */
        if ($model->status !== Review::HIDDEN) {
            app(ReviewService::class)->hide($model, $reason);
        }
    }

    public function restore(Model $model): void
    {
        /** @var Review $model */
        if ($model->status === Review::HIDDEN) {
            app(ReviewService::class)->unhide($model);
        }
    }
}

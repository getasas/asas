<?php

declare(strict_types=1);

namespace Modules\Reviews\Exceptions;

use App\Core\Exceptions\DomainException;

/** Every refusal of the reviews module: a machine code, a message and the HTTP status. */
final class ReviewException extends DomainException
{
    public static function notYourSource(): self
    {
        return new self('REVIEW_NOT_YOUR_SOURCE', __('You can only review something you used yourself.'), 403);
    }

    public static function sourceNotFound(): self
    {
        return new self('REVIEW_SOURCE_NOT_FOUND', __('Nothing to review was found.'), 404);
    }

    public static function notCompleted(): self
    {
        return new self('REVIEW_SOURCE_NOT_COMPLETED', __('You can review it after it is completed.'), 422);
    }

    public static function windowClosed(int $days): self
    {
        return new self('REVIEW_WINDOW_CLOSED', __('A review can be written up to :days days after completion.', ['days' => $days]), 422);
    }

    public static function alreadyReviewed(): self
    {
        return new self('REVIEW_ALREADY_EXISTS', __('You have already reviewed this.'), 409);
    }

    public static function notReviewable(): self
    {
        return new self('REVIEW_NOT_REVIEWABLE', __('This cannot be reviewed without a completed booking or order.'), 422);
    }

    public static function editClosed(): self
    {
        return new self('REVIEW_EDIT_CLOSED', __('This review can no longer be edited.'), 403);
    }

    public static function invalidScores(string $message): self
    {
        return new self('REVIEW_INVALID_SCORES', $message, 422);
    }

    public static function noCriteria(): self
    {
        return new self('REVIEW_NO_CRITERIA', __('Ratings are not set up yet.'), 422);
    }

    public static function illegalMove(string $message): self
    {
        return new self('REVIEW_ILLEGAL_MOVE', $message, 409);
    }

    public static function alreadyReplied(): self
    {
        return new self('REVIEW_ALREADY_REPLIED', __('This review already has a reply.'), 409);
    }

    public static function notPublished(): self
    {
        return new self('REVIEW_NOT_PUBLISHED', __('Only a published review can get a reply.'), 409);
    }
}

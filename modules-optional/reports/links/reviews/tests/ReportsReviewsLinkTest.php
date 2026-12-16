<?php

declare(strict_types=1);

namespace Modules\Reports\Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Reports\Links\ReviewReportTarget;
use Modules\Reports\Models\Report;
use Modules\Reports\Testing\ReportsHelpers;
use Modules\Reviews\Models\Review;
use Tests\TestCase;

/** The reports + reviews link: a published review can be reported and hidden through reviews. Needs reviews. */
final class ReportsReviewsLinkTest extends TestCase
{
    use RefreshDatabase, ReportsHelpers;

    private User $author;

    protected function setUp(): void
    {
        parent::setUp();

        $this->requiresAdmin();
        $this->seed();
        ReviewReportTarget::register();
        config(['reports.auto_hide_after' => 'off', 'reports.limit_per_day' => 20]);

        $this->author = $this->member(['full_name' => 'Author']);
    }

    private function review(string $status = Review::PUBLISHED): Review
    {
        $review = new Review;
        $review->forceFill([
            'reviewable_type' => 'provider', 'reviewable_id' => 1, 'author_id' => $this->author->id, 'overall' => 4.5,
            'comment'         => 'not good', 'status' => $status, 'published_at' => now(), 'dedupe_key' => 'author:'.$this->author->id.':provider:1:'.uniqid(),
        ])->save();

        return $review;
    }

    public function test_a_published_review_is_reported_and_a_pending_or_own_one_is_not(): void
    {
        $review = $this->review();
        $other  = $this->member();

        $this->api('POST', '/client/reports', $other, ['type' => 'review', 'id' => $review->id, 'reason' => 'misleading'])->assertCreated();
        $this->assertSame($this->author->id, Report::query()->sole()->reported_user_id);
        $this->assertSame(4.5, Report::query()->sole()->snapshot['stars']);

        $this->api('POST', '/client/reports', $this->author, ['type' => 'review', 'id' => $review->id, 'reason' => 'misleading'])->assertStatus(422);
        $this->api('POST', '/client/reports', $other, ['type' => 'review', 'id' => $this->review(Review::PENDING)->id, 'reason' => 'spam'])->assertNotFound();
    }

    public function test_the_admin_hides_and_restores_the_review_through_reviews(): void
    {
        $review = $this->review();
        $id     = $this->api('POST', '/client/reports', $this->member(), ['type' => 'review', 'id' => $review->id, 'reason' => 'spam'])->json('data.id');
        $admin  = $this->staff(['admin.reports.decide', 'admin.reports.restore-content']);

        $this->api('POST', "/admin/reports/{$id}/decision", $admin, ['decision' => 'actioned', 'note' => 'spam'])->assertOk();
        $this->assertSame(Review::HIDDEN, $review->refresh()->status);

        $this->api('POST', "/admin/reports/{$id}/restore-content", $admin)->assertOk();
        $this->assertSame(Review::PUBLISHED, $review->refresh()->status);
    }
}

<?php

declare(strict_types=1);

namespace Modules\Reviews\Tests;

use App\Support\Modules\AccountEraser;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Modules\Reviews\Models\Review;
use Modules\Reviews\Models\ReviewAggregate;
use Modules\Reviews\Services\Aggregator;
use Modules\Reviews\Testing\ReviewsHelpers;
use Tests\TestCase;

/** Single mode: who may review what and when, one review per source, edit and delete, moderation, the stored average. */
final class ReviewsFlowTest extends TestCase
{
    use RefreshDatabase, ReviewsHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootReviews();
    }

    protected function tearDown(): void
    {
        $this->tearDownReviews();
        parent::tearDown();
    }

    private function average(int $target = 7): ?string
    {
        $average = ReviewAggregate::query()->where(['reviewable_type' => 'provider', 'reviewable_id' => $target, 'criterion_id' => 0])->first()?->average;

        return $average === null ? null : number_format((float) $average, 2, '.', ''); // sqlite hands decimals back as numbers
    }

    public function test_a_customer_reviews_a_completed_source_and_the_average_is_stored(): void
    {
        $customer = $this->client();

        $res = $this->review($customer, $this->finished($customer), ['stars' => 4, 'comment' => ' Nice place '])->assertCreated();

        $res->assertJsonPath('data.overall', '4.00')->assertJsonPath('data.status', 'published')->assertJsonPath('data.comment', 'Nice place')
            ->assertJsonPath('data.reviewable.type', 'provider')->assertJsonPath('data.reviewable.id', 7);
        $this->assertSame('4.00', $this->average());

        $other = $this->client();
        $this->review($other, $this->finished($other), ['stars' => 5])->assertCreated();
        $this->assertSame('4.50', $this->average());

        $this->assertSame(['count' => 2, 'average' => '4.50', 'criteria' => []], app(Aggregator::class)->summary('provider', 7));
    }

    public function test_only_the_customer_of_a_completed_source_may_review(): void
    {
        $customer = $this->client();
        $source   = $this->finished($customer);

        $this->review($this->client(), $source)->assertStatus(403)->assertJsonPath('data.error_code', 'REVIEW_NOT_YOUR_SOURCE');
        $this->review($customer, $this->source->add($customer->id, 7, null))->assertStatus(422)->assertJsonPath('data.error_code', 'REVIEW_SOURCE_NOT_COMPLETED');
        $this->review($customer, 999)->assertStatus(404)->assertJsonPath('data.error_code', 'REVIEW_SOURCE_NOT_FOUND');
        $this->api('POST', '/client/reviews', null, ['source_type' => 'fake_order', 'source_id' => $source, 'stars' => 5])->assertUnauthorized();
        $this->assertSame(0, Review::query()->count());
    }

    public function test_stars_must_be_a_whole_number_from_one_to_five(): void
    {
        $customer = $this->client();

        foreach ([0, 6, -1] as $stars) {
            $this->review($customer, $this->finished($customer), ['stars' => $stars])->assertStatus(422)->assertJsonPath('data.error_code', 'REVIEW_INVALID_SCORES');
        }

        $this->review($customer, $this->finished($customer), ['stars' => 'x'])->assertStatus(422);
        $this->api('POST', '/client/reviews', $customer, ['source_type' => 'fake_order', 'source_id' => $this->finished($customer)])->assertStatus(422); // no stars
        $this->assertSame(0, Review::query()->count());
    }

    public function test_the_window_after_completion_is_an_option(): void
    {
        $customer = $this->client();
        $old      = $this->finished($customer, completedAt: CarbonImmutable::now()->subDays(31));

        $this->review($customer, $old)->assertStatus(422)->assertJsonPath('data.error_code', 'REVIEW_WINDOW_CLOSED');

        config(['reviews.window_days' => '90']);
        $this->review($customer, $old)->assertCreated();

        config(['reviews.window_days' => 'none']);
        $older = $this->finished($customer, completedAt: CarbonImmutable::now()->subYears(2));
        $this->review($customer, $older)->assertCreated();
    }

    public function test_one_review_per_source_and_a_deleted_review_still_blocks(): void
    {
        $customer = $this->client();
        $source   = $this->finished($customer);

        $id = $this->review($customer, $source)->assertCreated()->json('data.id');
        $this->review($customer, $source)->assertStatus(409)->assertJsonPath('data.error_code', 'REVIEW_ALREADY_EXISTS');

        $this->api('DELETE', "/client/reviews/{$id}", $customer)->assertOk();
        $this->assertNull($this->average()); // no published review left
        $this->review($customer, $source)->assertStatus(409); // deleting and reviewing again would game the average
        $this->assertSame(1, Review::withTrashed()->count());
    }

    public function test_a_review_without_a_source_needs_an_allowed_type_and_is_one_per_author(): void
    {
        $customer = $this->client();
        $body     = ['reviewable_type' => 'user', 'reviewable_id' => $customer->id, 'stars' => 3];

        $this->api('POST', '/client/reviews', $customer, $body)->assertStatus(422)->assertJsonPath('data.error_code', 'REVIEW_NOT_REVIEWABLE');

        config(['reviews.direct_types' => ['user']]); // the alias `user` is mapped by identity
        $this->api('POST', '/client/reviews', $customer, $body)->assertCreated()->assertJsonPath('data.source', null);
        $this->api('POST', '/client/reviews', $customer, $body)->assertStatus(409);
        $this->api('POST', '/client/reviews', $customer, ['reviewable_id' => 999999] + $body)->assertStatus(404);
    }

    public function test_the_author_edits_within_the_edit_window_only(): void
    {
        $customer = $this->client();
        $id       = $this->review($customer, $this->finished($customer), ['stars' => 2])->json('data.id');

        $this->api('PUT', "/client/reviews/{$id}", $customer, ['stars' => 5, 'comment' => 'better'])->assertOk()
            ->assertJsonPath('data.overall', '5.00')->assertJsonPath('data.comment', 'better');
        $this->assertSame('5.00', $this->average());
        $this->api('PUT', "/client/reviews/{$id}", $this->client(), ['stars' => 1])->assertNotFound(); // not theirs

        $this->travelTo(CarbonImmutable::parse('2026-12-16 07:00:00')); // 49 hours later
        $this->api('PUT', "/client/reviews/{$id}", $customer, ['stars' => 1])->assertStatus(403)->assertJsonPath('data.error_code', 'REVIEW_EDIT_CLOSED');
        $this->assertSame('5.00', $this->average());

        config(['reviews.edit_hours' => 'off']);
        $this->travelTo(CarbonImmutable::parse('2026-12-14 06:00:00'));
        $this->api('PUT', "/client/reviews/{$id}", $customer, ['stars' => 1])->assertStatus(403);
    }

    public function test_pending_moderation_hides_until_approved_and_a_changed_comment_goes_back(): void
    {
        config(['reviews.moderation' => 'pending']);
        $customer = $this->client();
        $id       = $this->review($customer, $this->finished($customer), ['stars' => 4, 'comment' => 'ok'])->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');

        $this->assertNull($this->average()); // nothing published yet
        $this->api('GET', '/client/reviews?reviewable_type=provider&reviewable_id=7', null)->assertOk()->assertJsonPath('data.meta.total', 0)->assertJsonPath('data.summary.count', 0);

        $admin = $this->superAdmin();
        $this->api('POST', "/admin/reviews/{$id}/approve", $admin)->assertOk()->assertJsonPath('data.status', 'published');
        $this->assertSame('4.00', $this->average());
        $this->api('POST', "/admin/reviews/{$id}/approve", $admin)->assertStatus(409)->assertJsonPath('data.error_code', 'REVIEW_ILLEGAL_MOVE');

        $this->api('PUT', "/client/reviews/{$id}", $customer, ['stars' => 5])->assertOk()->assertJsonPath('data.status', 'published'); // stars only: stays
        $this->api('PUT', "/client/reviews/{$id}", $customer, ['comment' => 'changed'])->assertOk()->assertJsonPath('data.status', 'pending');
        $this->assertSame(0, (int) ReviewAggregate::query()->where('criterion_id', 0)->value('reviews_count'));
    }

    public function test_in_publish_mode_an_edit_keeps_the_review_published(): void
    {
        $customer = $this->client();
        $id       = $this->review($customer, $this->finished($customer))->json('data.id');

        $this->api('PUT', "/client/reviews/{$id}", $customer, ['comment' => 'new text'])->assertOk()->assertJsonPath('data.status', 'published');
    }

    public function test_admin_hides_and_shows_a_review_and_the_average_follows(): void
    {
        $a = $this->client();
        $b = $this->client();
        $this->review($a, $this->finished($a), ['stars' => 5])->assertCreated();
        $id = $this->review($b, $this->finished($b), ['stars' => 1])->json('data.id');
        $this->assertSame('3.00', $this->average());

        $admin = $this->superAdmin();
        $this->api('POST', "/admin/reviews/{$id}/hide", $admin, ['reason' => 'abuse'])->assertOk()->assertJsonPath('data.status', 'hidden')->assertJsonPath('data.hidden_reason', 'abuse');
        $this->assertSame('5.00', $this->average());
        $this->api('POST', "/admin/reviews/{$id}/hide", $admin)->assertStatus(409);
        $this->api('PUT', "/client/reviews/{$id}", $b, ['stars' => 4])->assertStatus(403); // a hidden review is not editable
        $this->api('GET', '/client/reviews/mine', $b)->assertOk()->assertJsonPath('data.items.0.status', 'hidden');

        $this->api('POST', "/admin/reviews/{$id}/unhide", $admin)->assertOk()->assertJsonPath('data.status', 'published');
        $this->assertSame('3.00', $this->average());

        $list = $this->api('GET', '/admin/reviews?status=published', $admin)->assertOk();
        $this->assertSame(2, $list->json('data.meta.total'));
        $this->api('GET', "/admin/reviews/{$id}", $admin)->assertOk()->assertJsonPath('data.author.name', 'Sara Ali');
    }

    public function test_the_public_list_shows_published_reviews_with_first_names_and_the_stored_summary(): void
    {
        $a = $this->client();
        $this->review($a, $this->finished($a), ['stars' => 3, 'comment' => 'fine'])->assertCreated();
        $this->review($a, $this->finished($a, 8), ['stars' => 5])->assertCreated(); // another provider

        $res = $this->api('GET', '/client/reviews?reviewable_type=provider&reviewable_id=7', null)->assertOk();
        $res->assertJsonPath('data.summary.count', 1)->assertJsonPath('data.summary.average', '3.00')->assertJsonPath('data.items.0.author.name', 'Sara')
            ->assertJsonMissingPath('data.items.0.status')->assertJsonMissingPath('data.items.0.author.id')->assertJsonPath('data.meta.total', 1);

        $this->api('GET', '/client/reviews', null)->assertStatus(422);
        $this->api('GET', '/client/reviews?reviewable_type=provider&reviewable_id=7&per_page=1000', null)->assertOk()->assertJsonPath('data.meta.per_page', 50);
        $this->api('GET', '/client/reviews/criteria', null)->assertOk()->assertJsonPath('data.mode', 'single')->assertJsonPath('data.criteria', []);
    }

    public function test_deleting_a_review_removes_it_from_the_lists_and_the_average(): void
    {
        $a  = $this->client();
        $id = $this->review($a, $this->finished($a), ['stars' => 2])->json('data.id');
        $b  = $this->client();
        $this->review($b, $this->finished($b), ['stars' => 4]);

        $this->api('DELETE', "/client/reviews/{$id}", $this->client())->assertNotFound();
        $this->api('DELETE', "/client/reviews/{$id}", $a)->assertOk();

        $this->assertSame('4.00', $this->average());
        $this->assertSame(1, Review::query()->count());
        $this->assertSame(0, count($this->api('GET', '/client/reviews/mine', $a)->json('data.items')));
    }

    public function test_the_rebuild_command_repairs_a_drifted_average(): void
    {
        $a = $this->client();
        $this->review($a, $this->finished($a), ['stars' => 4]);
        ReviewAggregate::query()->where('criterion_id', 0)->update(['average' => '1.00', 'reviews_count' => 9, 'stars_sum' => 9]);

        $this->artisan('reviews:rebuild-aggregates')->assertSuccessful();

        $this->assertSame('4.00', $this->average());
        $this->assertSame(1, (int) ReviewAggregate::query()->where('criterion_id', 0)->value('reviews_count'));
    }

    public function test_account_deletion_clears_the_comment_and_keeps_the_stars(): void
    {
        $a  = $this->client();
        $id = $this->review($a, $this->finished($a), ['stars' => 3, 'comment' => 'my phone is 0555'])->json('data.id');

        $this->assertTrue(AccountEraser::has('reviews'));
        AccountEraser::run($a);

        $this->assertNull(Review::query()->find($id)->comment);
        $this->assertSame('3.00', $this->average());
    }

    public function test_admin_routes_are_all_under_rbac_and_the_guest_and_client_routes_are_not(): void
    {
        $admin = $this->staff(['admin.reviews.index']);
        $this->api('GET', '/admin/reviews', $admin)->assertOk();
        $this->api('POST', '/admin/reviews/1/hide', $admin)->assertForbidden();
        $this->api('GET', '/admin/reviews', $this->client())->assertForbidden();

        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->getName() ?? '', 'admin.reviews.') || str_starts_with($route->getName() ?? '', 'admin.review-criteria.')) {
                $this->assertContains('rbac.auto', $route->gatherMiddleware(), $route->getName());
            }

            if (str_starts_with($route->getName() ?? '', 'client.reviews.') && $route->getName() !== 'client.reviews.index' && $route->getName() !== 'client.reviews.criteria') {
                $this->assertNotContains('rbac.auto', $route->gatherMiddleware(), $route->getName());
            }
        }
    }
}

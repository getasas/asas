<?php

declare(strict_types=1);

namespace Modules\Reviews\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Reviews\Exceptions\ReviewsMisconfigured;
use Modules\Reviews\Models\ReviewAggregate;
use Modules\Reviews\Models\ReviewCriterion;
use Modules\Reviews\ReviewsServiceProvider;
use Modules\Reviews\Services\Aggregator;
use Modules\Reviews\Testing\ReviewsHelpers;
use Tests\TestCase;

/** Multi mode: the admin's criteria, one rating each, the overall as their average, an average per criterion. */
final class ReviewsMultiTest extends TestCase
{
    use RefreshDatabase, ReviewsHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootReviews(['criteria' => 'multi']);
    }

    protected function tearDown(): void
    {
        $this->tearDownReviews();
        parent::tearDown();
    }

    public function test_the_admin_manages_criteria_and_the_form_lists_the_active_ones(): void
    {
        $admin = $this->superAdmin();

        $this->api('POST', '/admin/review-criteria', $admin, ['key' => 'quality', 'name_ar' => 'الجودة', 'name_en' => 'Quality', 'sort_order' => 2])->assertCreated()->assertJsonPath('data.is_active', true);
        $this->api('POST', '/admin/review-criteria', $admin, ['key' => 'time', 'name_ar' => 'الالتزام بالوقت', 'sort_order' => 1])->assertCreated();
        $this->api('POST', '/admin/review-criteria', $admin, ['key' => 'time', 'name_ar' => 'x'])->assertStatus(422); // key is unique
        $this->api('POST', '/admin/review-criteria', $admin, ['key' => 'Bad Key', 'name_ar' => 'x'])->assertStatus(422);

        $id = ReviewCriterion::query()->where('key', 'quality')->value('id');
        $this->api('PUT', "/admin/review-criteria/{$id}", $admin, ['name_en' => 'Quality of work', 'key' => 'other'])->assertOk()->assertJsonPath('data.name_en', 'Quality of work')->assertJsonPath('data.key', 'quality');

        $this->api('GET', '/client/reviews/criteria', null)->assertOk()->assertJsonPath('data.mode', 'multi')
            ->assertJsonPath('data.criteria.0.key', 'time')->assertJsonPath('data.criteria.1.key', 'quality');

        $this->api('PUT', "/admin/review-criteria/{$id}", $admin, ['is_active' => false])->assertOk();
        $this->assertCount(1, $this->api('GET', '/client/reviews/criteria', null)->json('data.criteria'));
        $this->api('GET', '/admin/review-criteria', $admin)->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_every_active_criterion_is_rated_and_the_overall_is_their_average(): void
    {
        $this->criterion('quality', 1);
        $this->criterion('time', 2);
        $this->criterion('old', 3, active: false);
        $customer = $this->client();

        $this->review($customer, $this->finished($customer), ['scores' => ['quality' => 5]])->assertStatus(422)->assertJsonPath('data.error_code', 'REVIEW_INVALID_SCORES');
        $this->review($customer, $this->finished($customer), ['scores' => ['quality' => 5, 'time' => 4, 'old' => 1]])->assertStatus(422);
        $this->review($customer, $this->finished($customer), ['scores' => ['quality' => 5, 'time' => 9]])->assertStatus(422);

        $res = $this->review($customer, $this->finished($customer), ['scores' => ['quality' => 5, 'time' => 4], 'comment' => 'good'])->assertCreated();
        $res->assertJsonPath('data.overall', '4.50')->assertJsonPath('data.scores.0.key', 'quality')->assertJsonPath('data.scores.1.stars', 4);

        $other = $this->client();
        $this->review($other, $this->finished($other), ['scores' => ['quality' => 4, 'time' => 4]])->assertCreated();

        $summary = app(Aggregator::class)->summary('provider', 7);
        $this->assertSame(2, $summary['count']);
        $this->assertSame('4.25', $summary['average']);
        $this->assertSame(['quality' => '4.50', 'time' => '4.00'], collect($summary['criteria'])->pluck('average', 'key')->all());
    }

    public function test_the_overall_keeps_two_decimals_and_a_new_criterion_counts_only_its_own_reviews(): void
    {
        $this->criterion('quality', 1);
        $this->criterion('time', 2);
        $this->criterion('value', 3);
        $a = $this->client();
        $this->review($a, $this->finished($a), ['scores' => ['quality' => 5, 'time' => 4, 'value' => 4]])->assertCreated()->assertJsonPath('data.overall', '4.33');

        $this->criterion('staff', 4); // added later: old reviews lack it
        $b = $this->client();
        $this->review($b, $this->finished($b), ['scores' => ['quality' => 3, 'time' => 3, 'value' => 3, 'staff' => 1]])->assertCreated();

        $by = collect(app(Aggregator::class)->summary('provider', 7)['criteria'])->keyBy('key');
        $this->assertSame(1, $by['staff']['count']);
        $this->assertSame('1.00', $by['staff']['average']); // divided by its own count, not by 2 reviews
        $this->assertSame('4.00', $by['quality']['average']);
        $this->assertSame(2, $by['quality']['count']);
    }

    public function test_an_edit_replaces_the_ratings_and_a_deactivated_criterion_keeps_old_scores(): void
    {
        $quality = $this->criterion('quality', 1);
        $this->criterion('time', 2);
        $customer = $this->client();
        $id       = $this->review($customer, $this->finished($customer), ['scores' => ['quality' => 2, 'time' => 2]])->json('data.id');

        $quality->forceFill(['is_active' => false])->save();
        $this->criterion('value', 3);

        $this->api('GET', '/client/reviews?reviewable_type=provider&reviewable_id=7', null)->assertOk()->assertJsonPath('data.items.0.scores.0.key', 'quality'); // history intact
        $this->api('PUT', "/client/reviews/{$id}", $customer, ['scores' => ['time' => 5]])->assertStatus(422); // value is now active too
        $this->api('PUT', "/client/reviews/{$id}", $customer, ['scores' => ['time' => 5, 'value' => 3]])->assertOk()->assertJsonPath('data.overall', '4.00');

        $this->assertSame('4.00', number_format((float) ReviewAggregate::query()->where('criterion_id', 0)->value('average'), 2, '.', ''));
    }

    public function test_multi_mode_with_no_criteria_refuses_instead_of_guessing(): void
    {
        $customer = $this->client();

        $this->review($customer, $this->finished($customer), ['scores' => ['x' => 5]])->assertStatus(422)->assertJsonPath('data.error_code', 'REVIEW_NO_CRITERIA');
    }

    public function test_a_bad_option_value_is_refused_at_boot(): void
    {
        config(['reviews.moderation' => 'sometimes']);

        $this->expectException(ReviewsMisconfigured::class);
        $this->app->getProvider(ReviewsServiceProvider::class)->boot();
    }
}

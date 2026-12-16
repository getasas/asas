<?php

declare(strict_types=1);

namespace Modules\Reviews\Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Providers\Models\Provider;
use Modules\Providers\Models\ProviderMember;
use Modules\Providers\Testing\ProvidersHelpers;
use Modules\Reviews\Models\Review;
use Modules\Reviews\Support\ReviewSources;
use Modules\Reviews\Testing\FakeSource;
use Tests\TestCase;

/** The providers link: the provider answers a review once. Lives in the link, so it runs only when providers is installed. */
final class ReviewsProvidersLinkTest extends TestCase
{
    use ProvidersHelpers, RefreshDatabase;

    private FakeSource $source;

    protected function setUp(): void
    {
        parent::setUp();

        if (! class_exists(Provider::class)) {
            $this->markTestSkipped('providers module not installed');
        }

        $this->bootProviders();
        config(['reviews.moderation' => 'publish', 'reviews.window_days' => '30', 'reviews.edit_hours' => '48', 'reviews.criteria' => 'single']);
        ReviewSources::register($this->source = new FakeSource);
    }

    /** @return array{0: Provider, 1: User, 2: int} the provider, its owner and a review of it */
    private function reviewed(): array
    {
        $owner    = $this->client();
        $provider = $this->activeProvider($owner);
        $customer = $this->client();
        $source   = $this->source->add($customer->id, $provider->id, now()->subDay());
        $review   = $this->api('POST', '/client/reviews', $customer, ['source_type' => 'fake_order', 'source_id' => $source, 'stars' => 4, 'comment' => 'ok'])->assertCreated()->json('data.id');

        return [$provider, $owner, $review];
    }

    public function test_the_owner_replies_once_and_the_reply_cannot_change(): void
    {
        [$provider, $owner, $review] = $this->reviewed();
        $base                        = "/provider/{$provider->id}/reviews";

        $this->api('GET', $base, $owner)->assertOk()->assertJsonPath('data.summary.count', 1)->assertJsonPath('data.items.0.id', $review);
        $this->api('POST', "{$base}/{$review}/reply", $owner, ['text' => 'Thank you'])->assertOk()->assertJsonPath('data.reply.text', 'Thank you');
        $this->api('POST', "{$base}/{$review}/reply", $owner, ['text' => 'Again'])->assertStatus(409)->assertJsonPath('data.error_code', 'REVIEW_ALREADY_REPLIED');
        $this->assertSame('Thank you', Review::query()->find($review)->reply);

        $this->api('GET', '/client/reviews?reviewable_type=provider&reviewable_id='.$provider->id, null)->assertJsonPath('data.items.0.reply.text', 'Thank you');
    }

    public function test_staff_and_other_providers_cannot_reply_and_a_hidden_review_gets_no_reply(): void
    {
        [$provider, $owner, $review] = $this->reviewed();
        $staff                       = $this->client();
        ProviderMember::query()->forceCreate(['provider_id' => $provider->id, 'user_id' => $staff->id, 'role' => ProviderMember::STAFF]);
        $stranger = $this->client();
        $other    = $this->activeProvider($stranger);

        $this->api('POST', "/provider/{$provider->id}/reviews/{$review}/reply", $staff, ['text' => 'x'])->assertForbidden();
        $this->api('POST', "/provider/{$provider->id}/reviews/{$review}/reply", $stranger, ['text' => 'x'])->assertNotFound(); // providers hides a provider from non-members
        $this->api('POST', "/provider/{$other->id}/reviews/{$review}/reply", $stranger, ['text' => 'x'])->assertNotFound(); // not its review

        $this->api('POST', "/admin/reviews/{$review}/hide", $this->superAdmin())->assertOk();
        $this->api('POST', "/provider/{$provider->id}/reviews/{$review}/reply", $owner, ['text' => 'x'])->assertStatus(409)->assertJsonPath('data.error_code', 'REVIEW_NOT_PUBLISHED');
        $this->api('POST', "/provider/{$provider->id}/reviews/{$review}/reply", $owner, ['text' => ''])->assertStatus(422);
    }

    public function test_a_manager_may_reply(): void
    {
        [$provider, , $review] = $this->reviewed();
        $manager               = $this->client();
        ProviderMember::query()->forceCreate(['provider_id' => $provider->id, 'user_id' => $manager->id, 'role' => ProviderMember::MANAGER]);

        $this->api('POST', "/provider/{$provider->id}/reviews/{$review}/reply", $manager, ['text' => 'Welcome back'])->assertOk();
    }
}

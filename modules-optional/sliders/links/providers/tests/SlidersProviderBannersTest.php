<?php

declare(strict_types=1);

namespace Modules\Sliders\Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\Approvals\Models\ApprovalRequest;
use Modules\Providers\Models\Provider;
use Modules\Providers\Models\ProviderMember;
use Modules\Providers\Testing\ProvidersHelpers;
use Modules\Sliders\Models\Slider;
use Modules\Sliders\Testing\SlidersHelpers;
use Tests\TestCase;

/** A provider asks, an admin approves in approvals, customers see only what was approved. */
final class SlidersProviderBannersTest extends TestCase
{
    use ProvidersHelpers, RefreshDatabase, SlidersHelpers;

    protected function setUp(): void
    {
        parent::setUp();

        if (! class_exists(Provider::class)) {
            $this->markTestSkipped('providers module not installed');
        }

        Storage::fake('public');
        $this->bootProviders();
        config(['sliders.provider_banners' => 'on', 'sliders.provider_pending_cap' => 5]);
    }

    /** @return array{0: Provider, 1: User, 2: string} */
    private function shop(): array
    {
        $owner = $this->client();
        $provider = $this->activeProvider($owner);

        return [$provider, $owner, "/provider/{$provider->id}/banners"];
    }

    private function send(string $url, User $owner, array $over = [])
    {
        return $this->api('POST', $url, $owner, $over + ['title' => 'Ours', 'image' => $this->uploadedImage()]);
    }

    private function decide(int $bannerId, string $action, array $body = []): void
    {
        $id = ApprovalRequest::query()->where('approvable_type', 'slider')->where('approvable_id', $bannerId)->where('status', 'pending')->value('id');
        $this->api('POST', "/admin/approvals/{$id}/{$action}", $this->superAdmin(), $body)->assertOk();
    }

    public function test_a_new_banner_is_public_only_after_approval_and_after_the_platforms(): void
    {
        [$provider, $owner, $url] = $this->shop();
        $this->banner('platform', ['sort_order' => 50]);

        $id = $this->send($url, $owner, ['target_type' => 'provider', 'target_id' => $provider->id])
            ->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');
        $this->assertSame(['platform'], $this->publicTitles());

        $this->decide($id, 'approve');

        $this->assertSame(['platform', 'Ours'], $this->publicTitles());
        $this->assertSame(['Ours'], $this->publicTitles("?provider_id={$provider->id}"));

        $provider->forceFill(['status' => Provider::SUSPENDED])->save();
        $this->assertSame(['platform'], $this->publicTitles());

        $provider->forceFill(['status' => Provider::ACTIVE])->save();
        config(['sliders.provider_banners' => 'off']);
        $this->assertSame(['platform'], $this->publicTitles());
        $this->api('GET', $url, $owner)->assertNotFound();
    }

    public function test_a_change_waits_while_the_approved_banner_stays_up(): void
    {
        [, $owner, $url] = $this->shop();
        $id = $this->send($url, $owner)->json('data.id');
        $this->decide($id, 'approve');
        $old = Slider::query()->findOrFail($id)->image;

        $this->api('PUT', "{$url}/{$id}", $owner, ['title' => 'New', 'image' => $this->uploadedImage()])
            ->assertOk()->assertJsonPath('data.title', 'Ours')->assertJsonPath('data.waiting', true)->assertJsonPath('data.pending_change.title', 'New');
        $this->assertSame($old, Slider::query()->findOrFail($id)->image);
        $this->api('PUT', "{$url}/{$id}", $owner, ['title' => 'Third'])->assertStatus(409)->assertJsonPath('data.error_code', 'APPROVAL_PENDING');

        // the held image is not an orphan upload
        $this->travel(7)->days();
        $this->artisan('media:clean-orphaned');
        $this->decide($id, 'approve');

        $banner = Slider::query()->findOrFail($id);
        $this->assertSame('New', $banner->title);
        $this->assertNotSame($old, $banner->image);
        $this->assertSame(1, $banner->media()->count());
    }

    public function test_rejections_keep_the_reason_and_a_rejected_banner_can_be_sent_again(): void
    {
        [, $owner, $url] = $this->shop();
        $id = $this->send($url, $owner)->json('data.id');
        $this->decide($id, 'reject', ['reason' => 'Blurry']);

        $this->api('GET', "{$url}/{$id}", $owner)->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.reject_reason', 'Blurry');
        $this->api('PUT', "{$url}/{$id}", $owner, ['image' => $this->uploadedImage()])->assertOk()->assertJsonPath('data.status', 'pending');
        $this->decide($id, 'approve');

        $this->api('PUT', "{$url}/{$id}", $owner, ['title' => 'Bad'])->assertOk();
        $this->decide($id, 'reject', ['reason' => 'No']);

        $this->api('GET', "{$url}/{$id}", $owner)->assertJsonPath('data.status', 'active')->assertJsonPath('data.title', 'Ours')->assertJsonPath('data.waiting', false);
        $this->assertSame(['Ours'], $this->publicTitles());
    }

    public function test_a_provider_cannot_reach_beyond_its_own(): void
    {
        [$provider, $owner, $url] = $this->shop();
        [$other, $stranger] = $this->shop();
        $staff = $this->client();
        ProviderMember::query()->forceCreate(['provider_id' => $provider->id, 'user_id' => $staff->id, 'role' => ProviderMember::STAFF]);

        $this->send($url, $staff)->assertForbidden();
        $this->send($url, $owner, ['link' => 'https://example.com'])->assertStatus(422);
        $this->send($url, $owner, ['target_type' => 'provider', 'target_id' => $other->id])->assertStatus(422);
        $this->api('POST', $url, $owner, ['title' => 'No image'])->assertStatus(422);

        $id = $this->send($url, $owner, ['placement' => 'x', 'is_active' => false, 'sort_order' => -5])->assertCreated()
            ->assertJsonPath('data.placement', 'home')->assertJsonPath('data.is_active', true)->assertJsonPath('data.sort_order', 0)->json('data.id');

        $this->api('GET', "/provider/{$other->id}/banners/{$id}", $stranger)->assertNotFound();
        $this->api('GET', "{$url}/{$id}", $stranger)->assertNotFound();
    }

    public function test_the_waiting_cap_and_deleting(): void
    {
        config(['sliders.provider_pending_cap' => 1]);
        [, $owner, $url] = $this->shop();
        $id = $this->send($url, $owner)->json('data.id');

        $this->send($url, $owner)->assertStatus(409)->assertJsonPath('data.error_code', 'BANNER_TOO_MANY_WAITING');
        $this->api('DELETE', "{$url}/{$id}", $owner)->assertOk();
        $this->assertNull(Slider::find($id));
        $this->assertSame(0, ApprovalRequest::query()->where('status', 'pending')->count());

        $second = $this->send($url, $owner)->assertCreated()->json('data.id');
        $this->api('DELETE', "/admin/sliders/{$second}", $this->superAdmin())->assertOk();
        $this->assertSame(0, ApprovalRequest::query()->where('status', 'pending')->count());
    }
}

<?php

declare(strict_types=1);

namespace Modules\Sliders\Tests;

use App\Http\Resources\BaseResource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Sliders\Http\Resources\SliderDetailsResource;
use Modules\Sliders\Http\Resources\SliderResource;
use Modules\Sliders\Models\Slider;
use Modules\Sliders\Support\Viewer;
use Modules\Sliders\Testing\SlidersHelpers;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

final class SlidersTest extends TestCase
{
    use RefreshDatabase, SlidersHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        config(['sliders.placements' => ['home', 'category']]);
        $this->travelTo('2027-03-01 12:00:00');
    }

    private function admin(): static
    {
        $this->requiresAdmin();
        $this->seed();
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');

        return $this->withToken(JWTAuth::fromUser(User::where('email', 'admin@info.com')->firstOrFail()));
    }

    public function test_resources_extend_the_admin_base_resource(): void
    {
        $this->assertTrue(is_subclass_of(SliderResource::class, BaseResource::class));
        $this->assertTrue(is_subclass_of(SliderDetailsResource::class, BaseResource::class));
    }

    public function test_public_list_shows_active_banners_by_order_then_newest_with_their_image(): void
    {
        $this->banner('second', ['sort_order' => 2]);
        $this->banner('first-old', ['sort_order' => 1]);
        $this->banner('first-new', ['sort_order' => 1, 'image' => $this->uploadedImage()]);
        $this->banner('off', ['is_active' => false]);

        $this->assertSame(['first-new', 'first-old', 'second'], $this->publicTitles());

        $this->getJson('/api/v1/client/sliders')
            ->assertJsonStructure(['data' => [['id', 'title', 'subtitle', 'link', 'image', 'sort_order', 'is_active', 'created_at', 'updated_at', 'target']]]);
        $this->assertStringContainsString('uploads/test/', $this->getJson('/api/v1/client/sliders')->json('data.0.image'));
    }

    public function test_dates_hold_even_when_the_list_is_cached(): void
    {
        $this->banner('always');
        $this->banner('later', ['starts_at' => '2027-03-01 13:00:00']);
        $this->banner('ending', ['ends_at' => '2027-03-01 12:30:00']);

        $this->assertEqualsCanonicalizing(['always', 'ending'], $this->publicTitles());

        $this->travelTo('2027-03-01 12:30:00'); // the end is included
        $this->assertContains('ending', $this->publicTitles());

        $this->travelTo('2027-03-01 13:00:01');
        $this->assertEqualsCanonicalizing(['always', 'later'], $this->publicTitles());
    }

    public function test_placement_is_home_unless_asked(): void
    {
        $this->banner('on-home');
        $this->banner('on-category', ['placement' => 'category']);

        $this->assertSame(['on-home'], $this->publicTitles());
        $this->assertSame(['on-category'], $this->publicTitles('?placement=category'));
        $this->assertSame([], $this->publicTitles('?placement=nowhere'));
    }

    public function test_audience_follows_the_token(): void
    {
        if (! Viewer::canSignIn()) {
            $this->markTestSkipped('identity module not installed');
        }

        $this->banner('everyone');
        $this->banner('guests', ['audience' => Slider::GUESTS]);
        $this->banner('clients', ['audience' => Slider::CLIENTS]);

        $client = User::query()->create([
            'full_name' => 'Client', 'email' => 'c@example.test', 'phone' => '551234567',
            'password' => 'secret-pass-1', 'user_type' => 'client', 'is_active' => true,
        ]);

        $this->assertEqualsCanonicalizing(['everyone', 'guests'], $this->publicTitles());
        $this->assertEqualsCanonicalizing(['everyone', 'clients'], $this->publicTitles(token: JWTAuth::fromUser($client)));
        $this->assertEqualsCanonicalizing(['everyone', 'guests'], $this->publicTitles(token: 'not-a-token'));
    }

    public function test_a_banner_whose_target_cannot_be_opened_is_hidden(): void
    {
        $this->banner('gone', ['target_type' => 'nothing-registered', 'target_id' => 1]);
        $this->banner('plain');

        $this->assertSame(['plain'], $this->publicTitles());
    }

    public function test_slides_of_0_2_keep_their_image(): void
    {
        $banner = $this->banner('old', ['image' => $this->uploadedImage()]);
        DB::table('media')->where('model_type', 'slider')->update(['model_type' => 'Modules\\Sliders\\Models\\Slider']);
        $migration = require __DIR__.'/../database/migrations/2026_12_16_002000_add_banner_fields_to_sliders_table.php';

        $migration->rewriteMorphType('Modules\\Sliders\\Models\\Slider', 'slider');

        $this->assertStringContainsString('uploads/test/', $banner->fresh()->image);
    }

    public function test_admin_crud_cycle_and_guests_are_rejected(): void
    {
        $admin = $this->admin();

        $this->withoutToken()->getJson('/api/v1/admin/sliders')->assertUnauthorized();
        $admin = $this->admin();
        $admin->getJson('/api/v1/admin/sliders')->assertOk()->assertJsonStructure(['status', 'message', 'data']);
        $admin->postJson('/api/v1/admin/sliders', [])->assertStatus(422);

        $admin->postJson('/api/v1/admin/sliders', [
            'title' => 'Autumn', 'sort_order' => 9, 'placement' => 'category', 'image' => $this->uploadedImage(),
            'starts_at' => '2027-03-02T10:00:00+03:00', 'ends_at' => '2027-03-03T10:00:00+03:00',
        ])->assertSuccessful();
        $banner = Slider::where('title', 'Autumn')->firstOrFail();
        $this->assertSame('2027-03-02 07:00:00', $banner->getRawOriginal('starts_at'));

        $admin->getJson("/api/v1/admin/sliders/{$banner->id}")->assertOk()->assertJsonPath('data.placement', 'category');
        $admin->putJson("/api/v1/admin/sliders/{$banner->id}", ['title' => 'Winter'])->assertSuccessful();
        $this->assertSame('Winter', $banner->fresh()->title);

        $admin->deleteJson("/api/v1/admin/sliders/{$banner->id}")->assertOk();
        $this->assertNull(Slider::find($banner->id));
    }

    public function test_admin_input_is_checked(): void
    {
        $admin = $this->admin();
        $banner = $this->banner('b', ['starts_at' => '2027-03-05 00:00:00', 'link' => 'https://example.com']);
        $url = "/api/v1/admin/sliders/{$banner->id}";

        $admin->putJson($url, ['ends_at' => '2027-03-04T00:00:00Z'])->assertStatus(422);
        $admin->putJson($url, ['placement' => 'nowhere'])->assertStatus(422);
        $admin->putJson($url, ['audience' => 'staff'])->assertStatus(422);
        $admin->putJson($url, ['link' => 'javascript:alert(1)'])->assertStatus(422);
        $admin->putJson($url, ['target_type' => 'offer'])->assertStatus(422);
        $admin->putJson($url, ['target_type' => 'nothing-registered', 'target_id' => 1])->assertStatus(422);
    }
}

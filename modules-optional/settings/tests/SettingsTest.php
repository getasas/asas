<?php

declare(strict_types=1);

namespace Modules\Settings\Tests;

use App\Contracts\Settings\AppConfigReaderInterface;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Settings\Database\Seeders\AppConfigSeeder;
use Modules\Settings\Models\AppConfig;
use Modules\Settings\Services\AppConfigReader;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

final class SettingsTest extends TestCase
{
    use RefreshDatabase;

    private function as(?string $token = null): static
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');

        return $token ? $this->withToken($token) : $this->withoutToken();
    }

    public function test_module_binds_the_database_reader(): void
    {
        $this->seed();

        $this->assertInstanceOf(AppConfigReader::class, app(AppConfigReaderInterface::class));
        $this->assertSame('#1d4ed8', app(AppConfigReaderInterface::class)->group('ui')['primary_color']);
    }

    public function test_seeding_again_keeps_admin_values_and_no_contact_detail_is_made_up(): void
    {
        $this->seed(AppConfigSeeder::class);
        $count = AppConfig::query()->count();

        foreach (['support_email', 'support_phone', 'whatsapp', 'facebook', 'instagram', 'twitter', 'tiktok'] as $key) {
            $this->assertSame('', (string) AppConfig::where('key', $key)->value('value'), $key);
        }

        AppConfig::where('key', 'primary_color')->update(['value' => '#000000']);
        $this->seed(AppConfigSeeder::class);

        $this->assertSame($count, AppConfig::query()->count());
        $this->assertSame('#000000', AppConfig::where('key', 'primary_color')->value('value'));
    }

    public function test_bootstrap_delivers_the_setting_groups(): void
    {
        $this->seed();

        $data = $this->as()->getJson('/api/v1/config/bootstrap')->assertOk()->json('data');

        $this->assertArrayHasKey('primary_color', $data['ui']);
        $this->assertSame([], $data['limits']);
    }

    public function test_admin_lists_and_updates_settings_and_guests_are_rejected(): void
    {
        $this->requiresAdmin();

        $this->seed();
        $token = JWTAuth::fromUser(User::where('email', 'admin@info.com')->firstOrFail());

        $this->as()->getJson('/api/v1/admin/settings')->assertUnauthorized();
        $this->as($token)->getJson('/api/v1/admin/settings')->assertOk()->assertJsonStructure(['status', 'message', 'data']);
        $this->as($token)->putJson('/api/v1/admin/settings', [])->assertStatus(422);

        $this->as($token)->putJson('/api/v1/admin/settings', ['settings' => [['key' => 'primary_color', 'value' => '#000000']]])->assertOk();
        $this->assertSame('#000000', AppConfig::where('key', 'primary_color')->value('value'));
        $this->assertSame('#000000', $this->as()->getJson('/api/v1/config/bootstrap')->json('data.ui.primary_color'));
    }

    public function test_client_cannot_use_admin_settings(): void
    {
        $this->requiresAdmin();

        $this->seed();
        $token = JWTAuth::fromUser(User::where('email', 'client@info.com')->firstOrFail());

        $this->assertContains($this->as($token)->getJson('/api/v1/admin/settings')->status(), [401, 403]);
    }

    public function test_client_reads_and_updates_own_preferences(): void
    {
        $this->requiresIdentity();
        $this->seed();
        $user  = User::where('email', 'client@info.com')->firstOrFail();
        $token = JWTAuth::fromUser($user);

        $this->as()->getJson('/api/v1/client/settings')->assertUnauthorized();
        $this->as($token)->getJson('/api/v1/client/settings')->assertOk()->assertJsonStructure(['data' => ['locale', 'allow_notifications']]);

        $this->as($token)->putJson('/api/v1/client/settings', ['locale' => 'xx'])->assertStatus(422);
        $this->as($token)->putJson('/api/v1/client/settings', ['allow_notifications' => false])->assertOk();
        $this->assertFalse((bool) $user->fresh()->allow_notifications);
    }
}

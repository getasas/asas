<?php

declare(strict_types=1);

namespace Modules\Favorites\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Favorites\Testing\FavoritesHelpers;
use Modules\Providers\Models\Provider;
use Tests\TestCase;

/** The providers link: only an active provider can be saved and shown. Lives in the link, so it runs with providers. */
final class FavoritesProvidersLinkTest extends TestCase
{
    use FavoritesHelpers, RefreshDatabase;

    public function test_a_provider_is_saved_shown_and_left_out_once_suspended(): void
    {
        $this->requiresIdentity();

        if (! class_exists(Provider::class)) {
            $this->markTestSkipped('providers module not installed');
        }

        $user     = $this->member();
        $provider = Provider::query()->forceCreate(['name_ar' => 'مزود', 'name_en' => 'Provider', 'status' => Provider::ACTIVE]);
        $pending  = Provider::query()->forceCreate(['name_ar' => 'جديد', 'status' => Provider::PENDING]);

        $this->api('PUT', "/client/favorites/provider/{$pending->id}", $user)->assertNotFound();
        $this->api('PUT', "/client/favorites/provider/{$provider->id}", $user)->assertOk();

        $item = $this->api('GET', '/client/favorites?type=provider', $user)->assertOk()->assertJsonPath('data.items.0.item.name_en', 'Provider')->json('data.items.0.item');
        $this->assertSame(['id', 'name_ar', 'name_en', 'logo'], array_keys($item));

        $provider->forceFill(['status' => Provider::SUSPENDED])->save();
        $this->api('GET', '/client/favorites', $user)->assertOk()->assertJsonPath('data.meta.total', 0);
    }
}

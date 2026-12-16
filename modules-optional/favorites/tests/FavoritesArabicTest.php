<?php

declare(strict_types=1);

namespace Modules\Favorites\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Favorites\Testing\FavoritesHelpers;
use Modules\Favorites\Testing\TestFavoriteType;
use Tests\TestCase;

/** Favorites answers in Arabic: its lines come from the module's lang/ar.json, the language from Accept-Language. */
final class FavoritesArabicTest extends TestCase
{
    use FavoritesHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->requiresIdentity();
        $this->isolateTypes(new TestFavoriteType);
    }

    protected function tearDown(): void
    {
        $this->restoreTypes();

        parent::tearDown();
    }

    public function test_the_messages_follow_the_header(): void
    {
        $user = $this->member();
        $ar   = ['Accept-Language' => 'ar'];

        $this->api('PUT', "/client/favorites/test_item/{$user->id}", $user, [], $ar)->assertOk()->assertJsonPath('message', 'تمت الإضافة إلى المفضلة.');
        $this->api('DELETE', "/client/favorites/test_item/{$user->id}", $user, [], $ar)->assertOk()->assertJsonPath('message', 'تمت الإزالة من المفضلة.');
        $this->api('PUT', '/client/favorites/test_item/999999', $user, [], $ar)->assertNotFound()->assertJsonPath('message', 'هذا العنصر غير موجود.');
        $this->api('PUT', "/client/favorites/test_item/{$user->id}", $user, [], ['Accept-Language' => 'en-US'])->assertJsonPath('message', 'Added to favorites.');
    }
}

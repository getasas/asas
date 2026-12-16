<?php

declare(strict_types=1);

namespace Modules\Favorites\Tests;

use App\Models\User;
use App\Support\Modules\AccountEraser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use LogicException;
use Modules\Favorites\Contracts\FavoriteType;
use Modules\Favorites\Models\Favorite;
use Modules\Favorites\Support\FavoriteTypes;
use Modules\Favorites\Testing\FavoritesHelpers;
use Modules\Favorites\Testing\TestFavoriteType;
use Tests\TestCase;

final class FavoritesTest extends TestCase
{
    use FavoritesHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->requiresIdentity();
        $this->isolateTypes(new TestFavoriteType, new TestFavoriteType('other_item'));
    }

    protected function tearDown(): void
    {
        $this->restoreTypes();

        parent::tearDown();
    }

    public function test_adding_twice_saves_once_and_removing_twice_succeeds(): void
    {
        $user = $this->member();
        $item = $this->member();

        $this->api('PUT', "/client/favorites/test_item/{$item->id}", $user)->assertOk()->assertJsonPath('data.is_favorite', true);
        $this->api('PUT', "/client/favorites/test_item/{$item->id}", $user)->assertOk();
        $this->assertSame(1, Favorite::query()->count());

        $this->api('DELETE', "/client/favorites/test_item/{$item->id}", $user)->assertOk()->assertJsonPath('data.is_favorite', false);
        $this->api('DELETE', "/client/favorites/test_item/{$item->id}", $user)->assertOk();
        $this->assertSame(0, Favorite::query()->count());
    }

    public function test_only_a_visible_item_of_a_known_type_can_be_added_and_only_by_a_logged_in_user(): void
    {
        $user   = $this->member();
        $hidden = $this->member(['is_active' => false]);

        $this->api('PUT', "/client/favorites/test_item/{$hidden->id}", $user)->assertNotFound();
        $this->api('PUT', '/client/favorites/test_item/999999', $user)->assertNotFound();
        $this->api('PUT', "/client/favorites/unknown/{$user->id}", $user)->assertNotFound();
        $this->api('PUT', "/client/favorites/test_item/{$user->id}", null)->assertUnauthorized();
        $this->api('GET', '/client/favorites', null)->assertUnauthorized();
        $this->assertSame(0, Favorite::query()->count());
    }

    public function test_the_list_is_newest_first_filtered_by_type_and_leaves_out_hidden_and_gone_items(): void
    {
        $user            = $this->member();
        [$a, $b, $c, $d] = [$this->member(), $this->member(), $this->member(), $this->member()];

        foreach ([['test_item', $a], ['test_item', $b], ['other_item', $c], ['test_item', $d]] as [$type, $item]) {
            $this->travel(1)->minutes();
            $this->api('PUT', "/client/favorites/{$type}/{$item->id}", $user)->assertOk();
        }

        $this->travelBack();
        $b->forceFill(['is_active' => false])->save();
        $d->forceDelete();

        $response = $this->api('GET', '/client/favorites', $user)->assertOk()
            ->assertJsonPath('data.meta.total', 2)
            ->assertJsonPath('data.meta.types', ['test_item', 'other_item'])
            ->assertJsonPath('data.items.0.type', 'other_item')
            ->assertJsonPath('data.items.0.item.id', $c->id)
            ->assertJsonPath('data.items.1.id', $a->id);
        $this->assertCount(2, $response->json('data.items'));

        $this->api('GET', '/client/favorites?type=test_item&per_page=1', $user)->assertOk()
            ->assertJsonPath('data.meta.total', 1)->assertJsonPath('data.items.0.id', $a->id);
        $this->api('GET', '/client/favorites?per_page=1&page=2', $user)->assertOk()->assertJsonPath('data.items.0.id', $a->id);
        $this->api('GET', '/client/favorites?type=unknown', $user)->assertStatus(422);

        // A hidden item stays saved: it can still be checked and removed.
        $this->api('GET', "/client/favorites/check?type=test_item&ids={$b->id}", $user)->assertOk()->assertJsonPath('data.ids', [$b->id]);
        $this->api('DELETE', "/client/favorites/test_item/{$b->id}", $user)->assertOk();
    }

    public function test_the_check_answers_for_the_callers_own_favorites(): void
    {
        $user    = $this->member();
        $other   = $this->member();
        [$a, $b] = [$this->member(), $this->member()];

        $this->api('PUT', "/client/favorites/test_item/{$a->id}", $user)->assertOk();
        $this->api('PUT', "/client/favorites/test_item/{$b->id}", $other)->assertOk();

        $this->api('GET', "/client/favorites/check?type=test_item&ids={$b->id},{$a->id},{$a->id}", $user)->assertOk()->assertJsonPath('data.ids', [$a->id]);
        $this->api('GET', "/client/favorites/check?type=test_item&ids[]={$a->id}&ids[]={$b->id}", $other)->assertOk()->assertJsonPath('data.ids', [$b->id]);
        $this->api('GET', '/client/favorites', $other)->assertJsonPath('data.meta.total', 1);

        $this->api('GET', '/client/favorites/check?type=test_item', $user)->assertStatus(422);
        $this->api('GET', '/client/favorites/check?type=test_item&ids=abc', $user)->assertStatus(422);
        $this->api('GET', '/client/favorites/check?type=unknown&ids=1', $user)->assertStatus(422);
        $this->api('GET', '/client/favorites/check?type=test_item&ids='.implode(',', range(1, 101)), $user)->assertStatus(422);
    }

    public function test_without_a_registered_type_the_list_is_empty_and_removing_still_works(): void
    {
        $user = $this->member();
        $item = $this->member();
        $this->api('PUT', "/client/favorites/test_item/{$item->id}", $user)->assertOk();

        $this->useTypes();

        $this->api('GET', '/client/favorites', $user)->assertOk()->assertJsonPath('data.meta.total', 0)->assertJsonPath('data.items', []);
        $this->api('DELETE', "/client/favorites/test_item/{$item->id}", $user)->assertOk();
        $this->assertSame(0, Favorite::query()->count());
    }

    public function test_an_alias_cannot_be_taken_by_another_class(): void
    {
        $clash = new class implements FavoriteType
        {
            public function alias(): string
            {
                return 'test_item';
            }

            public function visible(User $user): Builder
            {
                return User::query();
            }

            public function present(Collection $items): array
            {
                return [];
            }
        };

        $this->expectException(LogicException::class);

        FavoriteTypes::register($clash);
    }

    public function test_deleting_an_account_removes_its_favorites(): void
    {
        $user  = $this->member();
        $other = $this->member();
        $item  = $this->member();
        $this->api('PUT', "/client/favorites/test_item/{$item->id}", $user)->assertOk();
        $this->api('PUT', "/client/favorites/test_item/{$item->id}", $other)->assertOk();

        AccountEraser::run($user);

        $this->assertSame([$other->id], Favorite::query()->pluck('user_id')->all());
    }
}

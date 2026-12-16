<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use App\Support\Categories\CategoryUsage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * Categories as lookup lists: kinds, order, the public list, and no delete while an item is in use.
 */
final class CategoryListsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        CategoryUsage::flush();
        config(['categories.kinds' => ['general', 'specialty'], 'categories.delete_unregistered' => 'allow']);
    }

    protected function tearDown(): void
    {
        CategoryUsage::flush();
        parent::tearDown();
    }

    private function admin(): static
    {
        $this->requiresAdmin();
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');

        return $this->withToken(JWTAuth::fromUser(User::where('email', 'admin@info.com')->firstOrFail()));
    }

    private function guest(): static
    {
        app('auth')->forgetGuards();

        return $this->withoutToken();
    }

    private function item(array $attributes = [], string $name = 'Item'): Category
    {
        $item = Category::create($attributes + ['kind' => 'general', 'is_active' => true, 'sort_order' => 1]);
        $item->translateOrNew('en')->fill(['name' => $name]);
        $item->translateOrNew('ar')->fill(['name' => 'عنصر']);
        $item->save();

        return $item;
    }

    private function body(array $extra = []): array
    {
        return $extra + ['en' => ['name' => 'Dentistry'], 'ar' => ['name' => 'طب الأسنان']];
    }

    # ── kinds ────────────────────────────────────────────────────────────────

    public function test_a_new_item_is_in_the_general_list_and_goes_last(): void
    {
        $first  = $this->admin()->postJson('/api/v1/admin/categories', $this->body())->assertCreated()->json('data');
        $second = $this->admin()->postJson('/api/v1/admin/categories', $this->body())->assertCreated()->json('data');

        $this->assertSame('general', $first['kind']);
        $this->assertSame(1, $first['sort_order']);
        $this->assertSame(2, $second['sort_order']);
    }

    public function test_an_item_can_be_made_in_a_declared_list_only(): void
    {
        $this->admin()->postJson('/api/v1/admin/categories', $this->body(['kind' => 'specialty']))->assertCreated()->assertJsonPath('data.kind', 'specialty');
        $this->admin()->postJson('/api/v1/admin/categories', $this->body(['kind' => 'speciality']))->assertUnprocessable()->assertJsonPath('status', 'fail');
    }

    public function test_the_kinds_option_lists_the_lists_and_general_is_always_one(): void
    {
        config(['categories.kinds' => ['specialty']]);
        $this->item(['kind' => 'old-list']);

        $kinds = collect($this->admin()->getJson('/api/v1/admin/categories/kinds')->assertOk()->json('data.kinds'))->keyBy('kind');

        $this->assertTrue($kinds['specialty']['declared']);
        $this->assertSame(0, $kinds['specialty']['items']);
        $this->assertTrue($kinds['general']['declared']);
        $this->assertFalse($kinds['old-list']['declared']);
        $this->assertSame(1, $kinds['old-list']['items']);
    }

    public function test_a_child_takes_its_parents_list_and_cannot_be_in_another(): void
    {
        $parent = $this->item(['kind' => 'specialty']);

        $this->admin()->postJson('/api/v1/admin/categories', $this->body(['parent_id' => $parent->id]))->assertCreated()->assertJsonPath('data.kind', 'specialty');
        $this->admin()->postJson('/api/v1/admin/categories', $this->body(['parent_id' => $parent->id, 'kind' => 'general']))->assertUnprocessable();
        $this->admin()->putJson('/api/v1/admin/categories/'.$parent->id, ['parent_id' => $parent->id])->assertUnprocessable();
    }

    public function test_the_list_of_an_item_cannot_change(): void
    {
        $item = $this->item();

        $this->admin()->putJson('/api/v1/admin/categories/'.$item->id, ['kind' => 'specialty'])->assertUnprocessable();
        $this->admin()->putJson('/api/v1/admin/categories/'.$item->id, ['kind' => 'general', 'is_active' => false])->assertOk();
        $this->assertSame('general', $item->fresh()->kind);
        $this->assertFalse($item->fresh()->is_active);
    }

    public function test_the_admin_filters_by_list(): void
    {
        $this->item(['kind' => 'specialty']);
        $this->item();

        $rows = $this->admin()->getJson('/api/v1/admin/categories?filters[kind]=specialty')->assertOk()->json('data.categories');

        $this->assertCount(1, $rows);
        $this->assertSame('specialty', $rows[0]['kind']);
    }

    # ── order ────────────────────────────────────────────────────────────────

    public function test_siblings_are_put_in_order(): void
    {
        $a = $this->item(['sort_order' => 1]);
        $b = $this->item(['sort_order' => 2]);
        $c = $this->item(['sort_order' => 3]);

        $this->admin()->putJson('/api/v1/admin/categories/reorder', ['ids' => [$c->id, $a->id, $b->id]])->assertOk();

                $this->assertSame([$c->id, $a->id, $b->id], Category::query()->ordered()->pluck('id')->all());
    }

    public function test_items_of_different_lists_are_not_ordered_together(): void
    {
        $a = $this->item();
        $b = $this->item(['kind' => 'specialty']);

        $this->admin()->putJson('/api/v1/admin/categories/reorder', ['ids' => [$b->id, $a->id]])->assertUnprocessable();
        $this->admin()->putJson('/api/v1/admin/categories/reorder', ['ids' => [$a->id, $a->id]])->assertUnprocessable();
        $this->admin()->putJson('/api/v1/admin/categories/reorder', [])->assertUnprocessable();
    }

    public function test_a_list_can_hold_more_than_255_items(): void
    {
        $this->admin()->postJson('/api/v1/admin/categories', $this->body(['sort_order' => 70000]))->assertCreated()->assertJsonPath('data.sort_order', 70000);
    }

    # ── the app reads a list ─────────────────────────────────────────────────

    public function test_the_app_reads_active_items_of_the_general_list_in_order_without_signing_in(): void
    {
        $this->item(['sort_order' => 2], 'Second');
        $this->item(['sort_order' => 1], 'First');
        $this->item(['sort_order' => 3, 'is_active' => false], 'Off');
        $this->item(['sort_order' => 1, 'kind' => 'specialty'], 'Other list');

        $rows = $this->guest()->getJson('/api/v1/client/categories')->assertOk()->json('data');

        $this->assertSame(['First', 'Second'], array_column($rows, 'name'));
        $this->assertSame(['id', 'kind', 'name', 'description', 'image', 'parent_id', 'sort_order', 'is_active'], array_keys($rows[0]));
    }

    public function test_the_app_reads_another_list_by_kind(): void
    {
        $this->item(['kind' => 'specialty'], 'Dentistry');
        $this->item([], 'Product');

        $rows = $this->guest()->getJson('/api/v1/client/categories?kind=specialty')->assertOk()->json('data');

        $this->assertSame(['Dentistry'], array_column($rows, 'name'));
        $this->guest()->getJson('/api/v1/client/categories?kind=nothing')->assertNotFound()->assertJsonPath('data.error_code', 'CATEGORY_UNKNOWN_KIND');
    }

    public function test_an_item_turned_off_is_hidden_but_still_readable_by_id(): void
    {
        $off = $this->item(['is_active' => false], 'Off');
        $this->item([], 'On');

        $this->assertSame(['On'], array_column($this->guest()->getJson('/api/v1/client/categories')->json('data'), 'name'));

        $rows = $this->guest()->getJson('/api/v1/client/categories?ids[]='.$off->id)->assertOk()->json('data');
        $this->assertEqualsCanonicalizing(['On', 'Off'], array_column($rows, 'name'));
        $this->assertFalse(collect($rows)->firstWhere('name', 'Off')['is_active']);
    }

    public function test_the_app_filters_by_parent(): void
    {
        $parent = $this->item([], 'Parent');
        $this->item(['parent_id' => $parent->id], 'Child');

        $rows = $this->guest()->getJson('/api/v1/client/categories?parent_id='.$parent->id)->assertOk()->json('data');

        $this->assertSame(['Child'], array_column($rows, 'name'));
    }

    # ── no delete while in use ───────────────────────────────────────────────

    public function test_an_item_with_sub_items_is_not_deleted(): void
    {
        $parent = $this->item();
        $child  = $this->item(['parent_id' => $parent->id]);

        $this->admin()->deleteJson('/api/v1/admin/categories/'.$parent->id)->assertUnprocessable()->assertJsonPath('data.error_code', 'CATEGORY_HAS_CHILDREN');
        $this->assertModelExists($parent);

        $this->admin()->deleteJson('/api/v1/admin/categories/'.$child->id)->assertOk();
        $this->admin()->deleteJson('/api/v1/admin/categories/'.$parent->id)->assertOk();
    }

    public function test_an_item_that_registered_code_uses_is_not_deleted(): void
    {
        $used = [];
        CategoryUsage::using(function (Category $item) use (&$used): bool { return in_array($item->id, $used, true); }, key: 'test');
        $item = $this->item();
        $used = [$item->id];

        $this->admin()->deleteJson('/api/v1/admin/categories/'.$item->id)->assertUnprocessable()->assertJsonPath('data.error_code', 'CATEGORY_IN_USE');
        $this->assertModelExists($item);

        $used = [];
        $this->admin()->deleteJson('/api/v1/admin/categories/'.$item->id)->assertOk();
    }

    public function test_a_registered_column_blocks_the_delete(): void
    {
        Schema::create('test_lookup_users', function ($table) {
            $table->id();
            $table->unsignedBigInteger('specialty_id')->nullable();
        });
        CategoryUsage::column('test_lookup_users', 'specialty_id', 'specialty');
        CategoryUsage::column('missing_table', 'category_id');
        $item  = $this->item(['kind' => 'specialty']);
        $other = $this->item();
        DB::table('test_lookup_users')->insert(['specialty_id' => $item->id]);

        $this->admin()->deleteJson('/api/v1/admin/categories/'.$item->id)->assertUnprocessable()->assertJsonPath('data.error_code', 'CATEGORY_IN_USE');
        # same id number in a list the column is not registered for: not blocked
        $this->admin()->deleteJson('/api/v1/admin/categories/'.$other->id)->assertOk();

        Schema::drop('test_lookup_users');
    }

    public function test_delete_unregistered_allow_deletes_when_nothing_is_registered(): void
    {
        $item = $this->item();

        $this->admin()->deleteJson('/api/v1/admin/categories/'.$item->id)->assertOk();
        $this->assertModelMissing($item);
    }

    public function test_delete_unregistered_refuse_refuses_a_list_nobody_registered_for(): void
    {
        config(['categories.delete_unregistered' => 'refuse']);
        CategoryUsage::using(fn (): bool => false, 'specialty', 'specialty-users');
        $general   = $this->item();
        $specialty = $this->item(['kind' => 'specialty']);

        $this->admin()->deleteJson('/api/v1/admin/categories/'.$general->id)->assertUnprocessable()->assertJsonPath('data.error_code', 'CATEGORY_USAGE_UNKNOWN');
        $this->assertModelExists($general);
        $this->admin()->deleteJson('/api/v1/admin/categories/'.$specialty->id)->assertOk();
    }

    public function test_registering_twice_is_harmless(): void
    {
        CategoryUsage::column('categories', 'parent_id');
        CategoryUsage::column('categories', 'parent_id');

        $this->assertTrue(CategoryUsage::isCovered('general'));
    }

    # ── access ───────────────────────────────────────────────────────────────

    public function test_a_supervisor_needs_the_permission_for_the_new_admin_calls(): void
    {
        $this->requiresAdmin();
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');
        $token = JWTAuth::fromUser(User::where('email', 'supervisor@info.com')->firstOrFail());

        $this->withToken($token)->getJson('/api/v1/admin/categories/kinds')->assertForbidden();
        $this->withToken($token)->putJson('/api/v1/admin/categories/reorder', ['ids' => [1]])->assertForbidden();
    }
}

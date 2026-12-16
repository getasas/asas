<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Resources\BaseResource;
use App\Http\Resources\Admin\Category\CategoryDetailsResource;
use App\Http\Resources\Admin\Category\CategoryResource;
use App\Models\Category;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * Categories layer: admin CRUD, its permissions and its resources.
 */
final class CategoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $category = Category::create(['is_active' => true, 'sort_order' => 1]);
        $category->translateOrNew('en')->fill(['name' => 'Services', 'description' => 'A test category']);
        $category->translateOrNew('ar')->fill(['name' => 'خدمات', 'description' => 'تصنيف للاختبار']);
        $category->save();
    }

    /** Fresh request: the JWT guard caches the logged-in user inside one test process. */
    private function as(?string $email = null): static
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');

        return $email ? $this->withToken(JWTAuth::fromUser(User::where('email', $email)->firstOrFail())) : $this->withoutToken();
    }

    public function test_admin_crud_cycle(): void
    {
        $this->requiresAdmin();

        $first = $this->as('admin@info.com')->getJson('/api/v1/admin/categories')->assertOk()->json('data.categories.0');
        $this->assertArrayHasKey('id', $first);

        $this->as('admin@info.com')->getJson('/api/v1/admin/categories/'.$first['id'])->assertOk()->assertJsonPath('status', 'success');
        $this->as('admin@info.com')->getJson('/api/v1/admin/categories/999999')->assertNotFound()->assertJsonPath('status', 'fail');
        $this->as('admin@info.com')->postJson('/api/v1/admin/categories', [])->assertUnprocessable()->assertJsonPath('status', 'fail');
        $this->as('admin@info.com')->deleteJson('/api/v1/admin/categories/'.$first['id'])->assertOk()->assertJsonPath('status', 'success');
    }

    public function test_guests_and_clients_are_refused(): void
    {
        $this->requiresAdmin();

        $this->as()->getJson('/api/v1/admin/categories')->assertUnauthorized();
        $this->assertContains($this->as('client@info.com')->getJson('/api/v1/admin/categories')->status(), [401, 403]);
    }

    public function test_a_supervisor_needs_the_permission(): void
    {
        $this->requiresAdmin();

        $this->assertSame(403, $this->as('supervisor@info.com')->getJson('/api/v1/admin/categories')->status());

        User::where('email', 'supervisor@info.com')->firstOrFail()->role->permissions()
            ->attach(Permission::where('route_name', 'admin.categories.index')->value('id'));

        $this->assertSame(200, $this->as('supervisor@info.com')->getJson('/api/v1/admin/categories')->status());
    }

    public function test_resources_extend_the_admin_resource(): void
    {
        $this->assertTrue(is_subclass_of(CategoryResource::class, BaseResource::class));
        $this->assertTrue(is_subclass_of(CategoryDetailsResource::class, BaseResource::class));
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * Categories names its fields in Arabic: its lines come from lang/modules/categories/ar.json (loaded by
 * CoreServiceProvider) and the request's language from Accept-Language. The module has no message of its own:
 * its answers use the shell's lines, so the field names are what it translates.
 */
final class CategoriesArabicTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresAdmin();
        $this->seed();
    }

    public function test_field_names_in_validation_errors_are_arabic(): void
    {
        $token = JWTAuth::fromUser(User::where('email', 'admin@info.com')->firstOrFail());
        $body  = ['parent_id' => 999999, 'ar' => ['name' => 'خدمات'], 'en' => ['name' => 'Services']];

        $this->withToken($token)
            ->postJson('/api/v1/admin/categories', $body, ['Accept-Language' => 'ar'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'قيمة التصنيف الأعلى المختارة غير صحيحة.');
    }

    public function test_the_refusals_of_the_lists_are_arabic(): void
    {
        $token = JWTAuth::fromUser(User::where('email', 'admin@info.com')->firstOrFail());
        $item  = Category::create(['kind' => 'general', 'is_active' => true, 'sort_order' => 1]);
        Category::create(['kind' => 'general', 'is_active' => true, 'sort_order' => 2, 'parent_id' => $item->id]);

        $this->withToken($token)
            ->deleteJson('/api/v1/admin/categories/'.$item->id, [], ['Accept-Language' => 'ar'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'لهذا العنصر عناصر فرعية ولا يمكن حذفه. عطّله بدلاً من ذلك، أو احذف العناصر الفرعية أولاً.');

        $this->withoutToken()
            ->getJson('/api/v1/client/categories?kind=nothing', ['Accept-Language' => 'ar'])
            ->assertNotFound()
            ->assertJsonPath('message', 'هذه القائمة غير موجودة.');
    }
}

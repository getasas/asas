<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Bookings\Testing\BookingsHelpers;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

/** The categories + bookings link: an item a service uses is not deleted, an unused one is. */
final class CategoriesBookingsLinkTest extends TestCase
{
    use BookingsHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresAdmin();
        $this->seed();
        $this->bootBookings();
    }

    protected function tearDown(): void
    {
        $this->tearDownBookings();
        parent::tearDown();
    }

    private function item(string $kind = 'general'): Category
    {
        $item = Category::create(['kind' => $kind, 'is_active' => true, 'sort_order' => 1]);
        $item->translateOrNew('en')->fill(['name' => 'Grooming']);
        $item->save();

        return $item;
    }

    private function deleteAsAdmin(Category $item)
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');

        return $this->withToken(JWTAuth::fromUser(User::where('email', 'admin@info.com')->firstOrFail()))
            ->deleteJson('/api/v1/admin/categories/'.$item->id);
    }

    public function test_an_item_a_service_uses_cannot_be_deleted(): void
    {
        [, , $service] = $this->bookableProvider();
        $item          = $this->item();
        $service->forceFill(['category_id' => $item->id])->save();

        $this->deleteAsAdmin($item)->assertUnprocessable()->assertJsonPath('data.error_code', 'CATEGORY_IN_USE');
        $this->assertModelExists($item);

        $service->forceFill(['category_id' => null])->save();
        $this->deleteAsAdmin($item)->assertOk();
        $this->assertModelMissing($item);
    }

    public function test_an_item_of_another_list_with_the_same_id_number_is_not_blocked(): void
    {
        [, , $service] = $this->bookableProvider();
        $item          = $this->item('specialty');
        $service->forceFill(['category_id' => $item->id])->save();

        $this->deleteAsAdmin($item)->assertOk();
    }
}

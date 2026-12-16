<?php

declare(strict_types=1);

namespace Modules\StaticPages\Tests;

use App\Models\User;
use App\Support\EnumLabel;
use App\Support\Modules\RouteGroups;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\StaticPages\Enums\FAQType;
use Modules\StaticPages\Enums\StaticPageType;
use Modules\StaticPages\Http\Resources\FAQResource;
use Modules\StaticPages\Models\FAQ;
use Modules\StaticPages\Models\StaticPage;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

final class StaticPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_enum_label_uses_the_case_name_instead_of_the_backed_value(): void
    {
        $this->assertSame('Orders And Payment', EnumLabel::from(FAQType::ORDERS_AND_PAYMENT));
        $this->assertSame('Shipping And Delivery', EnumLabel::from(3, FAQType::class));
    }

    public function test_faq_resource_returns_the_enum_label(): void
    {
        $faq       = new FAQ;
        $faq->type = FAQType::ORDERS_AND_PAYMENT;

        $this->assertSame('Orders And Payment', FAQResource::make($faq)->resolve()['type']);
    }

    public function test_static_page_cast_returns_an_enum_for_label_conversion(): void
    {
        $page       = new StaticPage;
        $page->type = StaticPageType::PRIVACY_POLICY;

        $this->assertSame('Privacy Policy', EnumLabel::from($page->type));
    }

    public function test_admin_creates_a_terms_page_and_an_unknown_type_is_refused(): void
    {
        $this->requiresAdmin();

        $this->seed();
        $token = JWTAuth::fromUser(User::where('email', 'admin@info.com')->firstOrFail());
        $text  = ['ar' => ['title' => 'الشروط والأحكام', 'content' => 'نص'], 'en' => ['title' => 'Terms', 'content' => 'Text']];

        $this->getJson('/api/v1/client/pages/terms')->assertNotFound();
        $this->withToken($token)->postJson('/api/v1/admin/pages', ['type' => 'terms_of_use'] + $text)->assertStatus(422);
        $this->withToken($token)->postJson('/api/v1/admin/pages', ['type' => 'terms'] + $text)->assertSuccessful();
        $this->getJson('/api/v1/client/pages/terms')->assertOk();
    }

    public function test_client_routes_keep_their_names(): void
    {
        $router = app('router');

        foreach (['client.content.faqs', 'client.content.page'] as $name) {
            $this->assertTrue($router->has($name), "Missing route {$name}");
        }

        $this->assertSame('api/v1/client/faqs', $router->getRoutes()->getByName('client.content.faqs')->uri());
    }

    public function test_admin_routes_keep_their_names_and_permission_guard(): void
    {
        $this->requiresAdmin();

        $router = app('router');

        foreach (['admin.faqs.index', 'admin.faqs.store', 'admin.pages.index', 'admin.pages.destroy'] as $name) {
            $this->assertTrue($router->has($name), "Missing route {$name}");
        }

        $middleware = $router->getRoutes()->getByName('admin.pages.index')->gatherMiddleware();

        foreach (RouteGroups::middleware('admin') as $guard) {
            $this->assertContains($guard, $middleware);
        }
    }
}

<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Subscriptions\Testing\SubscriptionsHelpers;
use Tests\TestCase;

/** Subscriptions answers in Arabic: its lines come from the module's lang/ar.json, the language from Accept-Language. */
final class SubscriptionsArabicTest extends TestCase
{
    use RefreshDatabase, SubscriptionsHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootSubscriptions();
    }

    protected function tearDown(): void
    {
        $this->tearDownSubscriptions();
        parent::tearDown();
    }

    public function test_a_cancellation_answers_in_arabic(): void
    {
        $user         = $this->client();
        $subscription = $this->activeSubscription($user);

        $this->withHeader('Accept-Language', 'ar');

        $this->api('POST', "/client/subscriptions/{$subscription->id}/cancel", $user)
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('message', 'تم إلغاء الاشتراك بنجاح، ويبقى ساريًا حتى نهاية الفترة المدفوعة.');
    }

    public function test_field_names_in_validation_errors_are_arabic(): void
    {
        $this->withHeader('Accept-Language', 'ar');

        $this->api('POST', '/admin/subscription-plans', $this->superAdmin(), ['name_ar' => 'الأساسية', 'name_en' => 'Basic', 'period' => 'monthly'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'حقل السعر مطلوب.');
    }
}

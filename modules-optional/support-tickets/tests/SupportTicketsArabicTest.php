<?php

declare(strict_types=1);

namespace Modules\SupportTickets\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\SupportTickets\Testing\SupportTicketsHelpers;
use Tests\TestCase;

/** Support tickets answer in Arabic: the lines come from the module's lang/ar.json, the language from Accept-Language. */
final class SupportTicketsArabicTest extends TestCase
{
    use RefreshDatabase, SupportTicketsHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresIdentity();
        $this->bootTickets();
    }

    protected function tearDown(): void
    {
        $this->tearDownTickets();
        parent::tearDown();
    }

    public function test_answers_labels_and_errors_are_arabic(): void
    {
        $user = $this->client('User');
        $ar   = ['Accept-Language' => 'ar'];
        $data = ['subject' => 'مشكلة', 'category_id' => $this->categoryId(), 'message' => 'لا يعمل الدفع'];

        $this->api('POST', '/client/support-tickets', $user, $data, $ar)->assertCreated()
            ->assertJsonPath('message', 'تم فتح تذكرتك بنجاح.')
            ->assertJsonPath('data.status_label', 'بانتظار رد الدعم')
            ->assertJsonPath('data.category.name', 'عام');

        $this->api('GET', '/client/support-tickets/999999', $user, [], $ar)->assertNotFound()->assertJsonPath('message', 'التذكرة غير موجودة.');

        unset($data['subject']);
        $this->api('POST', '/client/support-tickets', $user, $data, $ar)->assertStatus(422)->assertJsonPath('message', 'حقل الموضوع مطلوب.');
    }
}

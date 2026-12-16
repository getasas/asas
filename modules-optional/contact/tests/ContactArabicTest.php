<?php

declare(strict_types=1);

namespace Modules\Contact\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Contact answers in Arabic: its lines come from the module's lang/ar.json, the language from Accept-Language. */
final class ContactArabicTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresIdentity();
    }

    public function test_sending_a_message_answers_in_arabic(): void
    {
        $this->postJson('/api/v1/client/contact', [
            'name' => 'سارة', 'email' => 'sara@example.com', 'subject' => 'استفسار', 'message' => 'سؤال عن طلبي',
        ], ['Accept-Language' => 'ar'])
            ->assertOk()
            ->assertJsonPath('message', 'تم إرسال رسالتك بنجاح');
    }

    public function test_field_names_in_validation_errors_are_arabic(): void
    {
        $this->postJson('/api/v1/client/contact', [
            'name' => 'سارة', 'email' => 'sara@example.com', 'message' => 'سؤال عن طلبي',
        ], ['Accept-Language' => 'ar'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'حقل الموضوع مطلوب.');
    }
}

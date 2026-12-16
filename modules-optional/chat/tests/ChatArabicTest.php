<?php

declare(strict_types=1);

namespace Modules\Chat\Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Chat\Testing\ChatHelpers;
use Modules\Chat\Testing\ChatTestRecord;
use Tests\TestCase;

/** Chat answers in Arabic: its lines come from the module's lang/ar.json, the language from Accept-Language. */
final class ChatArabicTest extends TestCase
{
    use ChatHelpers, RefreshDatabase;

    private User $customer;

    private ChatTestRecord $record;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootChat();

        $this->customer = $this->client('Customer');
        $this->record   = ChatTestRecord::make($this->customer->id, [$this->client('Member')->id]);
    }

    protected function tearDown(): void
    {
        $this->tearDownChat();
        parent::tearDown();
    }

    public function test_a_sent_message_answers_in_arabic(): void
    {
        $this->withHeader('Accept-Language', 'ar');

        $this->api('POST', "/client/chat/chat_test_record/{$this->record->id}/messages", $this->customer, ['body' => 'مرحبا'])
            ->assertCreated()
            ->assertJsonPath('message', 'تم إرسال الرسالة بنجاح.');
    }

    public function test_an_empty_message_is_refused_in_arabic(): void
    {
        $this->withHeader('Accept-Language', 'ar');

        $this->api('POST', "/client/chat/chat_test_record/{$this->record->id}/messages", $this->customer, [])
            ->assertStatus(422)
            ->assertJsonPath('message', 'يرجى كتابة رسالة أو إرفاق ملف.');
    }

    public function test_field_names_in_validation_errors_are_arabic(): void
    {
        $this->withHeader('Accept-Language', 'ar');

        $this->api('PUT', "/client/chat/chat_test_record/{$this->record->id}/messages/1", $this->customer, [])
            ->assertStatus(422)
            ->assertJsonPath('message', 'حقل نص الرسالة مطلوب.');
    }
}

<?php

declare(strict_types=1);

namespace Modules\StaticPages\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Static pages answers in Arabic: its lines come from the module's lang/ar.json, the language from Accept-Language. */
final class StaticPagesArabicTest extends TestCase
{
    use RefreshDatabase;

    public function test_faqs_answer_by_the_header(): void
    {
        $this->getJson('/api/v1/client/faqs', ['Accept-Language' => 'ar'])
            ->assertOk()
            ->assertJsonPath('message', 'تم جلب الأسئلة الشائعة بنجاح');

        $this->getJson('/api/v1/client/faqs', ['Accept-Language' => 'en-US'])
            ->assertOk()
            ->assertJsonPath('message', 'FAQs retrieved successfully');
    }
}

<?php

declare(strict_types=1);

namespace Modules\Providers\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Providers\Testing\ProvidersHelpers;
use Tests\TestCase;

/** Providers answers in Arabic: its lines come from the module's lang/ar.json, the language from Accept-Language. */
final class ProvidersArabicTest extends TestCase
{
    use ProvidersHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootProviders();
    }

    public function test_an_application_answers_in_arabic(): void
    {
        $this->withHeader('Accept-Language', 'ar');

        $this->api('POST', '/client/provider-applications', $this->client(), ['name_ar' => 'مزود'])
            ->assertCreated()
            ->assertJsonPath('message', 'تم إرسال طلبك بنجاح وهو بانتظار الموافقة.');
    }

    public function test_field_names_in_validation_errors_are_arabic(): void
    {
        $this->withHeader('Accept-Language', 'ar');

        $this->api('POST', '/client/provider-applications', $this->client(), [])
            ->assertStatus(422)
            ->assertJsonPath('message', 'حقل الاسم بالعربية مطلوب.');
    }
}

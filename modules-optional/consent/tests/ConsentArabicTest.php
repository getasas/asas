<?php

declare(strict_types=1);

namespace Modules\Consent\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Consent\Testing\ConsentHelpers;
use Tests\TestCase;

/** Consent answers in Arabic: its lines come from the module's lang/ar.json, the language from Accept-Language. */
final class ConsentArabicTest extends TestCase
{
    use ConsentHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootConsent();
    }

    public function test_blocking_accepting_and_validation_answer_in_arabic(): void
    {
        $document = $this->publish();
        $user     = $this->member();
        $arabic   = ['Accept-Language' => 'ar'];

        $this->api('GET', '/client/consent-probe', $user, [], $arabic)
            ->assertForbidden()
            ->assertJsonPath('message', 'يرجى الموافقة على أحدث سياسة خصوصية وشروط للمتابعة.')
            ->assertJsonPath('data.documents.0.title', 'عنوان privacy');
        $this->api('POST', '/client/consent/accept', $user, ['consents' => 'x'], $arabic)
            ->assertStatus(422)
            ->assertJsonPath('message', 'يجب أن يكون حقل الإصدارات الموافق عليها قائمة.');
        $this->api('POST', '/client/consent/accept', $user, ['consents' => [$document->id]], $arabic)
            ->assertOk()
            ->assertJsonPath('message', 'شكرًا لك، تم تسجيل موافقتك.');
    }
}

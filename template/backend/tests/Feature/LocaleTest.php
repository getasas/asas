<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * The language of an answer: the first tag of Accept-Language when it is a supported language, otherwise
 * config('app.locale'). The tests run with APP_LOCALE=en (phpunit.xml), so a test that sends no header reads English.
 */
class LocaleTest extends TestCase
{
    private const ARABIC = 'العنصر المطلوب غير موجود';

    private const ENGLISH = 'Resource not found';

    private function messageWith(array $headers): string
    {
        return (string) $this->getJson('/api/v1/no-such-route', $headers)->assertNotFound()->json('message');
    }

    /**
     * Laravel's test client sends `Accept-Language: en-us,en;q=0.5` (Symfony's default) when a test passes none,
     * so a request that carries no language at all has to be sent with the header set empty.
     */
    private function messageWithNoLanguage(): string
    {
        return $this->messageWith(['Accept-Language' => '']);
    }

    public function test_arabic_header_answers_in_arabic(): void
    {
        $this->assertSame(self::ARABIC, $this->messageWith(['Accept-Language' => 'ar']));
        $this->assertSame(self::ARABIC, $this->messageWith(['Accept-Language' => 'ar-SA,ar;q=0.9,en;q=0.8']));
    }

    public function test_a_regional_english_tag_answers_in_english(): void
    {
        config(['app.locale' => 'ar']);

        $this->assertSame(self::ENGLISH, $this->messageWith(['Accept-Language' => 'en-US']));
        $this->assertSame(self::ENGLISH, $this->messageWith(['Accept-Language' => 'EN-gb;q=0.8']));
    }

    public function test_no_header_or_an_unknown_language_uses_the_default(): void
    {
        $this->assertSame(self::ENGLISH, $this->messageWithNoLanguage());

        config(['app.locale' => 'ar']);

        $this->assertSame(self::ARABIC, $this->messageWithNoLanguage());
        $this->assertSame(self::ARABIC, $this->messageWith(['Accept-Language' => 'fr-FR']));
        $this->assertSame(self::ARABIC, $this->messageWith(['Accept-Language' => '*']));
    }

    public function test_validation_messages_and_shell_field_names_are_arabic(): void
    {
        app()->setLocale('ar');

        $validator = validator(['email' => ''], ['email' => 'required', 'phone' => 'required']);

        $this->assertSame('حقل البريد الإلكتروني مطلوب.', $validator->errors()->first('email'));
        $this->assertSame('حقل رقم الجوال مطلوب.', $validator->errors()->first('phone'));
    }

    public function test_a_module_in_modules_loads_its_own_arabic_file(): void
    {
        app()->setLocale('ar');

        # modules/Media/lang/ar.json, not lang/ar.json.
        $this->assertSame('الملف غير موجود', __('Media not found'));
        $this->assertSame('رمز التحقق الخاص بك: 123456', __('Your verification code is: :code', ['code' => '123456']));
    }

    public function test_translatable_content_uses_the_same_language_list(): void
    {
        $this->assertSame(config('app.locales'), config('translatable.locales'));
    }
}

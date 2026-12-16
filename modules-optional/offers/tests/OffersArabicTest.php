<?php

declare(strict_types=1);

namespace Modules\Offers\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Offers\Testing\OffersHelpers;
use Tests\TestCase;

/** Offers answers in Arabic: its lines come from the module's lang/ar.json, the language from Accept-Language. */
final class OffersArabicTest extends TestCase
{
    use OffersHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootOffers();
    }

    protected function tearDown(): void
    {
        $this->tearDownBookings();
        parent::tearDown();
    }

    public function test_a_new_offer_answers_in_arabic(): void
    {
        [$provider, $owner, $service] = $this->bookableProvider();
        $this->withHeader('Accept-Language', 'ar');

        $this->api('POST', "/provider/{$provider->id}/offers", $owner, $this->offerBody([$service->id]))
            ->assertCreated()
            ->assertJsonPath('message', 'تم إرسال العرض بنجاح وهو بانتظار الموافقة.');
    }

    public function test_field_names_in_validation_errors_are_arabic(): void
    {
        [$provider, $owner, $service] = $this->bookableProvider();
        $this->withHeader('Accept-Language', 'ar');

        $body = $this->offerBody([$service->id]);
        unset($body['ends_at']);

        $this->api('POST', "/provider/{$provider->id}/offers", $owner, $body)
            ->assertStatus(422)
            ->assertJsonPath('message', 'حقل موعد الانتهاء مطلوب.');
    }
}

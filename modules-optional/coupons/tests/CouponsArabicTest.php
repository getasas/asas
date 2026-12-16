<?php

declare(strict_types=1);

namespace Modules\Coupons\Tests;

require_once __DIR__.'/CouponTestCase.php';

/** Accept-Language: ar answers in Arabic, refusals and field names included. */
final class CouponsArabicTest extends CouponTestCase
{
    public function test_a_refusal_and_a_validation_error_read_in_arabic(): void
    {
        $user = $this->client();

        $this->api('POST', '/client/coupons/check', $user, ['code' => 'NOPE', 'amount' => '10'], ['Accept-Language' => 'ar'])
            ->assertStatus(422)->assertJsonPath('message', 'هذا الرمز غير صالح.');

        $message = $this->api('POST', '/client/coupons/check', $user, ['amount' => '10'], ['Accept-Language' => 'ar'])->assertStatus(422)->json('message');

        $this->assertStringContainsString('رمز الخصم', $message);
    }
}

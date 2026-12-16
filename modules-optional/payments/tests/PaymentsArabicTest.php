<?php

declare(strict_types=1);

namespace Modules\Payments\Tests;

require_once __DIR__.'/PaymentsTestCase.php';

/** Payments answers in Arabic when the request asks for it: its lines come from the module's lang/ar.json. */
final class PaymentsArabicTest extends PaymentsTestCase
{
    private function pay(array $body, string $key, array $headers = [])
    {
        return $this->actingAsUser($this->user)->postJson('/api/v1/client/payments', $body, ['Idempotency-Key' => $key, ...$headers]);
    }

    public function test_a_refused_currency_is_explained_in_arabic(): void
    {
        $this->pay(['amount' => 1000, 'currency' => 'USD'], 'ar-key-0001', ['Accept-Language' => 'ar'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'الدفع متاح بعملة SAR فقط.');

        $this->pay(['amount' => 1000, 'currency' => 'USD'], 'ar-key-0002')
            ->assertStatus(422)
            ->assertJsonPath('message', 'Payments are in SAR only.');
    }

    public function test_a_created_payment_is_confirmed_in_arabic(): void
    {
        $this->pay(['amount' => 1000], 'ar-key-0003', ['Accept-Language' => 'ar'])
            ->assertCreated()
            ->assertJsonPath('message', 'تم إنشاء عملية الدفع.');
    }
}

<?php

declare(strict_types=1);

namespace Modules\Payments\Tests;

use App\Support\Money;
use Modules\Payments\Services\PaymentService;

require_once __DIR__.'/PaymentsTestCase.php';

/**
 * `PAYMENTS_RETURN_URL=` (set but empty, as the installer writes it) must behave like an unset variable: the return URL
 * is then <APP_URL>/payments/return. env() returns "" for an empty variable and ignores its default, so the config file
 * does not rely on that default.
 */
final class ReturnUrlConfigTest extends PaymentsTestCase
{
    /** The module's config file read again with the given environment variables (null = not set). */
    private function returnUrlWith(?string $returnUrl, ?string $appUrl): string
    {
        $keep = [];

        foreach (['PAYMENTS_RETURN_URL' => $returnUrl, 'APP_URL' => $appUrl] as $key => $value) {
            $keep[$key] = [$_ENV[$key] ?? null, $_SERVER[$key] ?? null];

            if ($value === null) {
                unset($_ENV[$key], $_SERVER[$key]);
            } else {
                $_ENV[$key] = $_SERVER[$key] = $value;
            }
        }

        try {
            return (string) (require __DIR__.'/../config/payments.php')['return_url'];
        } finally {
            foreach ($keep as $key => [$env, $server]) {
                if ($env === null) {
                    unset($_ENV[$key]);
                } else {
                    $_ENV[$key] = $env;
                }

                if ($server === null) {
                    unset($_SERVER[$key]);
                } else {
                    $_SERVER[$key] = $server;
                }
            }
        }
    }

    public function test_an_empty_value_falls_back_to_the_app_url(): void
    {
        $this->assertSame('https://api.example.test/payments/return', $this->returnUrlWith('', 'https://api.example.test'));
    }

    public function test_an_unset_value_falls_back_to_the_app_url(): void
    {
        $this->assertSame('https://api.example.test/payments/return', $this->returnUrlWith(null, 'https://api.example.test'));
    }

    public function test_a_set_value_wins(): void
    {
        $this->assertSame('https://app.example.test/paid', $this->returnUrlWith('https://app.example.test/paid', 'https://api.example.test'));
    }

    public function test_a_trailing_slash_on_the_app_url_does_not_double_up(): void
    {
        $this->assertSame('https://api.example.test/payments/return', $this->returnUrlWith('', 'https://api.example.test/'));
    }

    public function test_with_no_app_url_either_the_url_is_still_absolute(): void
    {
        $this->assertSame('http://localhost/payments/return', $this->returnUrlWith('', ''));
        $this->assertSame('http://localhost/payments/return', $this->returnUrlWith(null, null));
    }

    public function test_the_stub_redirect_url_is_the_return_url_plus_the_charge_id(): void
    {
        config(['payments.return_url' => $this->returnUrlWith('', 'https://api.example.test')]);

        $payment = app(PaymentService::class)->create(Money::ofMinor(5000, 'SAR'), 'order-url', $this->user);

        $this->assertStringStartsWith('https://api.example.test/payments/return?stub=stub_', (string) $payment->redirect_url);
    }
}

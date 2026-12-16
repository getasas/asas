<?php

declare(strict_types=1);

namespace Modules\Payments\Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Models\Payment;
use Modules\Payments\Services\GatewayManager;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

/** Shared setup: fake credentials for every driver, a client user, helpers. Never hits a network. */
abstract class PaymentsTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requiresIdentity();

        config([
            'payments.driver'                         => 'stub',
            'payments.currency'                       => 'SAR',
            'payments.return_url'                     => 'https://app.example.test/return',
            'payments.drivers.moyasar.secret_key'     => 'sk_test_moyasar',
            'payments.drivers.moyasar.webhook_secret' => 'moyasar-hook-secret',
            'payments.drivers.tap.secret_key'         => 'sk_test_tap',
            'payments.drivers.hyperpay.access_token'  => 'hp-token',
            'payments.drivers.hyperpay.entity_id'     => 'hp-entity',
            'payments.drivers.hyperpay.webhook_key'   => bin2hex(str_repeat('k', 32)),
            'payments.drivers.paytabs.profile_id'     => '12345',
            'payments.drivers.paytabs.server_key'     => 'paytabs-server-key',
            'payments.drivers.stripe.secret_key'      => 'sk_test_stripe',
            'payments.drivers.stripe.webhook_secret'  => 'whsec_test',
        ]);

        $this->user = User::query()->create(['full_name' => 'Pay User', 'email' => 'pay@example.test', 'is_active' => true, 'user_type' => 'client']);
    }

    protected function makePayment(string $driver = 'stub', ?string $gatewayRef = 'gw_1', int $amount = 5000, string $currency = 'SAR', string $status = 'pending', ?string $reference = null): Payment
    {
        return Payment::query()->forceCreate([
            'user_id'           => $this->user->getKey(),
            'driver'            => $driver,
            'reference'         => $reference ?? 'ref-'.uniqid(),
            'gateway_reference' => $gatewayRef,
            'amount'            => $amount,
            'currency'          => $currency,
            'status'            => PaymentStatus::from($status),
        ]);
    }

    protected function actingAsUser(User $user): static
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');

        return $this->withToken(JWTAuth::fromUser($user));
    }

    protected function actingAsType(string $type): static
    {
        return $this->actingAsUser(User::query()->create(['full_name' => $type, 'email' => $type.uniqid().'@example.test', 'is_active' => true, 'user_type' => $type]));
    }

    protected function manager(): GatewayManager
    {
        return app(GatewayManager::class);
    }

    /** POST a raw body to the webhook route exactly as a gateway would (no JSON re-encoding). */
    protected function webhook(string $driver, string $rawBody, array $headers = [])
    {
        return $this->call('POST', "/api/v1/webhooks/payments/{$driver}", [], [], [], $this->transformHeadersToServerVars($headers + ['Content-Type' => 'application/json', 'Accept' => 'application/json']), $rawBody);
    }
}

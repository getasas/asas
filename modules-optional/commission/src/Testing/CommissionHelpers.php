<?php

declare(strict_types=1);

namespace Modules\Commission\Testing;

use App\Models\User;
use App\Support\Money;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Models\Payment;
use Modules\Payments\Models\PaymentDestination;
use Modules\Payments\Services\PaymentService;
use Modules\Payments\Support\PaymentResult;
use Modules\Providers\Models\Provider;
use Modules\Providers\Testing\ProvidersHelpers;

/** For tests in a TestCase with RefreshDatabase: call bootCommission() in setUp(). Payments are posted through the payments module itself. */
trait CommissionHelpers
{
    use ProvidersHelpers;

    protected User $payer;

    protected function bootCommission(): void
    {
        $this->bootProviders();
        config(['payments.split' => 'on', 'project.vat_rate' => '15', 'payments.driver' => 'stub', 'payments.currency' => 'SAR', 'payments.return_url' => 'https://app.example.test/return']);
        $this->payer = $this->client();
    }

    /** @param array<string, int> $shares destination => minor units */
    protected function pay(int $amount, string $reference, array $shares): Payment
    {
        $split   = array_map(fn ($destination, $minor) => ['destination' => (string) $destination, 'amount' => Money::ofMinor($minor, 'SAR')], array_keys($shares), array_values($shares));
        $service = app(PaymentService::class);
        $payment = $service->create(Money::ofMinor($amount, 'SAR'), $reference, $this->payer, null, [], $split);

        return $service->apply($payment, new PaymentResult(PaymentStatus::Paid));
    }

    protected function refund(Payment $payment, string $reference, int $minor): void
    {
        app(PaymentService::class)->refund($payment, $reference, Money::ofMinor($minor, 'SAR'));
    }

    /** Link the destination row (created by the first payment to it) to a provider. */
    protected function link(string $destination, Provider $provider): void
    {
        PaymentDestination::query()->where(['driver' => 'stub', 'destination' => $destination])->firstOrFail()->linkTo($provider);
    }
}

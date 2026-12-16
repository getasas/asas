<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Testing;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Modules\Payments\Models\Payment;
use Modules\Payments\Services\PaymentService;
use Modules\Subscriptions\Models\Plan;
use Modules\Subscriptions\Models\Subscription;
use Modules\Subscriptions\Services\SubscriptionFlow;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * For subscriptions tests in a TestCase with RefreshDatabase. Call bootSubscriptions() in setUp(). The clock is frozen
 * on 2026-12-16 10:00 UTC, the payments driver is the stub, VAT is 15%, renewal is manual, subscribers are users.
 */
trait SubscriptionsHelpers
{
    protected function bootSubscriptions(): void
    {
        CarbonImmutable::setTestNow('2026-12-16 10:00:00');
        Carbon::setTestNow('2026-12-16 10:00:00');

        $this->requiresAdmin();
        $this->seed();

        config([
            'payments.driver'               => 'stub',
            'payments.currency'             => 'SAR',
            'payments.return_url'           => 'https://app.example.test/return',
            'payments.saved_cards'          => 'off',
            'payments.stub_charge'          => 'paid',
            'project.vat_rate'              => '15',
            'subscriptions.subscribers'     => 'users',
            'subscriptions.renewal'         => 'manual',
            'subscriptions.grace_days'      => 7,
            'subscriptions.retry_days'      => '1,3,5',
            'subscriptions.trial'           => 'once',
            'subscriptions.reminder_days'   => '7,1',
            'subscriptions.pending_minutes' => 60,
        ]);
    }

    protected function tearDownSubscriptions(): void
    {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();
    }

    protected function api(string $method, string $path, ?User $as, array $data = [])
    {
        app('auth')->forgetGuards();
        app()->forgetInstance('tymon.jwt');
        app()->forgetInstance('tymon.jwt.auth');

        $client = $as ? $this->withToken(JWTAuth::fromUser($as)) : $this->withoutToken();

        return $client->json($method, '/api/v1'.$path, $data);
    }

    protected function client(array $extra = []): User
    {
        return User::query()->create($extra + [
            'full_name' => 'Client', 'email' => uniqid().'@example.test', 'phone' => '55'.random_int(1000000, 9999999),
            'password'  => 'secret-pass-1', 'user_type' => 'client', 'is_active' => true,
        ]);
    }

    protected function superAdmin(): User
    {
        return User::where('email', 'admin@info.com')->firstOrFail();
    }

    /** A plan of 100.00 SAR before VAT a month, no trial. */
    protected function plan(array $values = []): Plan
    {
        $plan = new Plan;
        $plan->forceFill($values + [
            'name_ar'    => 'الباقة', 'name_en' => 'Plan', 'price_minor' => 10000, 'currency' => 'SAR', 'period' => Plan::MONTHLY,
            'trial_days' => 0, 'status' => Plan::ACTIVE, 'sort_order' => 0, 'features' => ['max_staff' => 5, 'priority' => true],
        ])->save();

        return $plan;
    }

    protected function flow(): SubscriptionFlow
    {
        return app(SubscriptionFlow::class);
    }

    /** The stub gateway reports the payment as paid and payments settles it (PaymentPaid fires, the listener runs inline on the sync queue). */
    protected function settle(Payment $payment): Payment
    {
        $payment->forceFill(['meta' => array_merge($payment->meta ?? [], ['stub_status' => 'paid'])])->save();

        return app(PaymentService::class)->refresh($payment);
    }

    protected function failPayment(Payment $payment): Payment
    {
        $payment->forceFill(['meta' => array_merge($payment->meta ?? [], ['stub_status' => 'failed'])])->save();

        return app(PaymentService::class)->refresh($payment);
    }

    /** Subscribe and pay the first period: an active subscription. */
    protected function activeSubscription(?User $user = null, ?Plan $plan = null, bool $saveCard = false): Subscription
    {
        $user ??= $this->client();
        [$subscription, $payment] = $this->flow()->subscribe($plan ?? $this->plan(), $user, $user, $saveCard, $saveCard);
        $this->settle($payment);

        return $subscription->refresh();
    }
}

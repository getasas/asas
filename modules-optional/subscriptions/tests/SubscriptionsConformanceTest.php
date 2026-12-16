<?php

declare(strict_types=1);

namespace Modules\Subscriptions\Tests;

use App\Models\User;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Ledger\AccountType;
use Modules\Ledger\Ledger;
use Modules\Ledger\Platform;
use Modules\Ledger\Support\VatLine;
use Modules\Ledger\Testing\LedgerConformance;
use Modules\Payments\Models\Payment;
use Modules\Payments\Services\PaymentService;
use Modules\Subscriptions\Models\Plan;
use Modules\Subscriptions\Models\Subscription;
use Modules\Subscriptions\Models\SubscriptionPeriod;
use Modules\Subscriptions\Services\SubscriptionPayments;
use Modules\Subscriptions\Testing\SubscriptionsHelpers;
use Tests\TestCase;

/**
 * Every money module passes the ledger conformance checks (docs/MODULE-CONVENTIONS.md). Subscriptions never posts: a
 * period is a payments sale (`meta.sale`), and payments posts sales and VAT payable. Here a period's payment is made
 * through the module's own payment code (SubscriptionPayments) with the conformance key as its reference, paid on the
 * stub gateway, and the journal is read back.
 */
final class SubscriptionsConformanceTest extends TestCase
{
    use LedgerConformance, RefreshDatabase, SubscriptionsHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootSubscriptions();
    }

    protected function tearDown(): void
    {
        $this->tearDownSubscriptions();
        parent::tearDown();
    }

    protected function conformancePost(string $key): void
    {
        $user = User::query()->where('email', $key.'@example.test')->first() ?? $this->client(['email' => $key.'@example.test']);
        $plan = Plan::query()->first()                                       ?? $this->plan();

        $subscription = Subscription::query()->where('payer_id', $user->id)->first();

        if ($subscription === null) {
            [$subscription] = $this->flow()->subscribe($plan, $user, $user);
            SubscriptionPeriod::query()->where('subscription_id', $subscription->id)->update(['payment_reference' => $key]);
        }

        $period  = SubscriptionPeriod::query()->where('subscription_id', $subscription->id)->firstOrFail();
        $payment = app(SubscriptionPayments::class)->start($subscription, $period);

        $this->settle($payment);
    }

    protected function conformanceSplit(Money $total): ?array
    {
        $line = VatLine::fromGross($total, '15');

        return [$line->net, $line->vat];
    }

    public function test_a_paid_period_posts_the_sale_with_its_vat_per_line(): void
    {
        $subscription = $this->activeSubscription();

        $payment = Payment::query()->where('reference', 'subscription:'.$subscription->id.':period:1:1')->firstOrFail();
        $ledger  = app(Ledger::class);

        $this->assertSame(11500, $payment->amount);
        $this->assertSame(10000, $ledger->balance(new Platform, 'sales', 'SAR')->minor);
        $this->assertSame(1500, $ledger->balance(new Platform, AccountType::VAT_PAYABLE, 'SAR')->minor);

        // a refund of the whole payment gives the VAT back with the sale
        app(PaymentService::class)->refund($payment, 'refund-1');
        $this->assertSame(0, $ledger->balance(new Platform, 'sales', 'SAR')->minor);
        $this->assertSame(0, $ledger->balance(new Platform, AccountType::VAT_PAYABLE, 'SAR')->minor);
    }
}

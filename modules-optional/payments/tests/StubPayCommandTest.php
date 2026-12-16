<?php

declare(strict_types=1);

namespace Modules\Payments\Tests;

use App\Support\Money;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Modules\Payments\Console\ReconcilePaymentsCommand;
use Modules\Payments\Console\StubPayCommand;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Events\PaymentPaid;
use Modules\Payments\Models\Payment;
use Modules\Payments\Models\PaymentEvent;
use Modules\Payments\PaymentsServiceProvider;
use Modules\Payments\Services\PaymentService;

require_once __DIR__.'/PaymentsTestCase.php';

/**
 * `payments:stub-pay` marks a stub payment as paid in local development. It must not exist anywhere but the local and
 * testing environments: not registered, and a refusal if it is called anyway.
 */
final class StubPayCommandTest extends PaymentsTestCase
{
    private function stubPayment(string $reference = 'order-1'): Payment
    {
        return app(PaymentService::class)->create(Money::ofMinor(5000, 'SAR'), $reference, $this->user);
    }

    public function test_it_marks_a_stub_payment_paid_by_id_through_the_real_webhook_path(): void
    {
        Event::fake([PaymentPaid::class]);
        $payment = $this->stubPayment();

        $this->assertSame(0, Artisan::call('payments:stub-pay', ['payment' => (string) $payment->getKey()]));
        $this->assertStringContainsString('status is now paid', Artisan::output());

        $payment->refresh();
        $this->assertSame(PaymentStatus::Paid, $payment->status);
        $this->assertNotNull($payment->paid_at);
        Event::assertDispatchedTimes(PaymentPaid::class, 1);
    }

    public function test_it_finds_the_payment_by_reference_and_a_second_run_changes_nothing(): void
    {
        Event::fake([PaymentPaid::class]);
        $payment = $this->stubPayment('order-by-ref');

        $this->assertSame(0, Artisan::call('payments:stub-pay', ['payment' => 'order-by-ref']));
        $this->assertSame(0, Artisan::call('payments:stub-pay', ['payment' => 'order-by-ref']));

        $this->assertSame(PaymentStatus::Paid, $payment->refresh()->status);
        Event::assertDispatchedTimes(PaymentPaid::class, 1);
    }

    public function test_status_failed_and_authorized_are_accepted_and_others_refused(): void
    {
        $failed = $this->stubPayment('order-failed');
        $this->assertSame(0, Artisan::call('payments:stub-pay', ['payment' => (string) $failed->getKey(), '--status' => 'failed']));
        $this->assertSame(PaymentStatus::Failed, $failed->refresh()->status);

        $held = $this->stubPayment('order-held');
        $this->assertSame(0, Artisan::call('payments:stub-pay', ['payment' => (string) $held->getKey(), '--status' => 'authorized']));
        $this->assertSame(PaymentStatus::Authorized, $held->refresh()->status);

        $other = $this->stubPayment('order-other');
        $this->assertSame(1, Artisan::call('payments:stub-pay', ['payment' => (string) $other->getKey(), '--status' => 'refunded']));
        $this->assertSame(PaymentStatus::Pending, $other->refresh()->status);
    }

    public function test_it_refuses_a_payment_of_another_driver_and_an_unknown_one(): void
    {
        $tap = $this->makePayment('tap', 'chg_1');

        $this->assertSame(1, Artisan::call('payments:stub-pay', ['payment' => (string) $tap->getKey()]));
        $this->assertSame(PaymentStatus::Pending, $tap->refresh()->status);

        $this->assertSame(1, Artisan::call('payments:stub-pay', ['payment' => '99999']));
        $this->assertStringContainsString('No stub payment', Artisan::output());
    }

    public function test_it_is_registered_in_local_and_testing(): void
    {
        foreach (['testing', 'local'] as $env) {
            $this->app['env'] = $env;

            $this->assertContains(StubPayCommand::class, PaymentsServiceProvider::consoleCommands(), $env);
        }

        $this->app['env'] = 'testing';
        $this->assertArrayHasKey('payments:stub-pay', Artisan::all(), 'the command is registered in this app (environment: testing)');
    }

    public function test_it_is_not_registered_and_refuses_to_run_in_production_staging_or_any_other_environment(): void
    {
        foreach (['production', 'staging', 'prod', 'development', 'demo'] as $env) {
            $this->app['env'] = $env;

            $this->assertNotContains(StubPayCommand::class, PaymentsServiceProvider::consoleCommands(), "{$env}: must not be registered");
            $this->assertContains(ReconcilePaymentsCommand::class, PaymentsServiceProvider::consoleCommands(), "{$env}: the other commands stay");
        }
    }

    public function test_called_anyway_in_production_or_staging_it_changes_nothing(): void
    {
        $payment = $this->stubPayment();

        foreach (['production', 'staging'] as $env) {
            $this->app['env'] = $env;
            $this->assertSame(1, Artisan::call('payments:stub-pay', ['payment' => (string) $payment->getKey()]), $env);
            $this->assertStringContainsString('only runs in the local and testing environments', Artisan::output());
        }

        $this->app['env'] = 'testing';
        $this->assertSame(PaymentStatus::Pending, $payment->refresh()->status);
        $this->assertSame(0, PaymentEvent::query()->count(), 'no webhook event was written');
    }
}

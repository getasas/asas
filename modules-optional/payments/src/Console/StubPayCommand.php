<?php

declare(strict_types=1);

namespace Modules\Payments\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Models\Payment;
use Modules\Payments\Services\PaymentService;
use Throwable;

/**
 * Local development only: stands in for the gateway of a stub payment by sending the app the signed webhook the stub
 * gateway would send ("the customer paid"). It goes through the real webhook path (PaymentService::handleWebhook), so
 * events, ledger postings and the idempotency rules run exactly as for a real payment.
 *
 * It exists only in the `local` and `testing` environments: the provider does not register it anywhere else (see
 * ALLOWED_ENVIRONMENTS and PaymentsServiceProvider), and handle() checks again, so a staging or production app has
 * neither the command nor a way to fake a payment with it.
 */
class StubPayCommand extends Command
{
    /** The only environments where the command is registered and runs. `staging` and `production` are not in it. */
    public const ALLOWED_ENVIRONMENTS = ['local', 'testing'];

    /** What the command may report to the app, as the stub gateway's webhook status. */
    private const STATUSES = ['paid', 'authorized', 'failed'];

    protected $signature = 'payments:stub-pay {payment : The payment id or its reference} {--status=paid : paid, authorized (manual capture) or failed}';

    protected $description = 'Local only: mark a stub payment as paid (or authorized, or failed) by sending the app the stub gateway\'s signed webhook';

    public static function allowedHere(): bool
    {
        return app()->environment(self::ALLOWED_ENVIRONMENTS);
    }

    public function handle(PaymentService $payments): int
    {
        if (! self::allowedHere()) {
            $this->error('payments:stub-pay only runs in the local and testing environments.');

            return self::FAILURE;
        }

        $status = (string) $this->option('status');

        if (! in_array($status, self::STATUSES, true)) {
            $this->error('The status must be one of: '.implode(', ', self::STATUSES).'.');

            return self::FAILURE;
        }

        $key     = (string) $this->argument('payment');
        $payment = Payment::query()
            ->where('driver', 'stub')
            ->where(fn ($q) => ctype_digit($key) ? $q->where('id', (int) $key)->orWhere('reference', $key) : $q->where('reference', $key))
            ->first();

        if ($payment === null) {
            $this->error("No stub payment with the id or reference `{$key}`. Only payments made with PAYMENTS_DRIVER=stub can be marked here.");

            return self::FAILURE;
        }

        if ($payment->gateway_reference === null) {
            $this->error("Payment {$payment->getKey()} has no gateway reference yet (its create got no answer); run payments:reconcile first.");

            return self::FAILURE;
        }

        $body = (string) json_encode(['id' => 'stub_cli_'.Str::lower(Str::random(16)), 'payment' => $payment->gateway_reference, 'status' => $status]);

        try {
            $result = $payments->handleWebhook('stub', $body, ['x-stub-signature' => hash_hmac('sha256', $body, (string) config('app.key'))]);
        } catch (Throwable $e) {
            $this->error("The app could not settle the payment: {$e->getMessage()}");

            return self::FAILURE;
        }

        $now = $payment->fresh()->status;

        $this->info("Payment {$payment->getKey()} ({$payment->reference}): webhook {$result}, status is now {$now->value}.");

        if ($result === 'processed' && $now !== PaymentStatus::from($status)) {
            $this->warn("It did not move to `{$status}` (a status only moves forward, or the amount did not match).");
        }

        return self::SUCCESS;
    }
}

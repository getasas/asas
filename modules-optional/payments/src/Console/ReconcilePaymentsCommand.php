<?php

declare(strict_types=1);

namespace Modules\Payments\Console;

use Illuminate\Console\Command;
use Modules\Payments\Contracts\FindsCharges;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Models\Payment;
use Modules\Payments\Services\GatewayManager;
use Modules\Payments\Services\PaymentService;
use Throwable;

/** Re-fetches pending payments the webhook never settled, and looks up payments whose create got no answer. Schedule it every few minutes. */
class ReconcilePaymentsCommand extends Command
{
    protected $signature = 'payments:reconcile {--minutes= : Only payments open (pending or authorized) longer than this (default config payments.reconcile_after_minutes)} {--limit=200 : Maximum payments per run}';

    protected $description = 'Re-fetch old pending and authorized payments from the gateway, look up payments in doubt, and settle them';

    public function handle(PaymentService $payments, GatewayManager $gateways): int
    {
        $minutes = (int) ($this->option('minutes') ?? config('payments.reconcile_after_minutes', 15));
        $limit   = max(1, (int) $this->option('limit'));
        $checked = $changed = $errors = $needPerson = 0;

        // Pending ones the webhook never settled, and authorized ones (manual capture) the gateway may have voided,
        // expired or captured from its dashboard. Each status gets its own limit, so neither starves the other.
        $open = collect([PaymentStatus::Pending, PaymentStatus::Authorized])->flatMap(fn (PaymentStatus $status) => Payment::query()
            ->where('status', $status)
            ->whereNotNull('gateway_reference')
            ->where('created_at', '<=', now()->subMinutes($minutes))
            ->orderBy('id')
            ->limit($limit)
            ->get());

        // Pending with no gateway id: a create that got no answer (in doubt), looked up by reference. Its own limit too.
        $inDoubt = Payment::query()
            ->where('status', PaymentStatus::Pending)
            ->whereNull('gateway_reference')
            ->where('created_at', '<=', now()->subMinutes($minutes))
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->filter(fn (Payment $payment) => $payment->isInDoubt());

        foreach ($open->concat($inDoubt) as $payment) {
            $checked++;
            $before = $payment->status;
            $doubt  = $payment->isInDoubt();

            try {
                $after = $payments->refresh($payment);
                $changed += $after->status !== $before || ($doubt && ! $after->isInDoubt()) ? 1 : 0;

                if ($after->isInDoubt() && ! $gateways->driver($payment->driver) instanceof FindsCharges) {
                    $needPerson++;
                    $this->warn("Payment {$payment->getKey()} ({$payment->reference}): create got no answer and `{$payment->driver}` cannot look charges up. Check the gateway dashboard.");
                }
            } catch (Throwable $e) {
                $errors++;
                report($e);
                $this->warn("Payment {$payment->getKey()}: {$e->getMessage()}");
            }
        }

        $this->info("Reconciled: {$checked} checked, {$changed} settled, {$errors} error(s), {$needPerson} in doubt for a person.");

        return $errors > 0 ? self::FAILURE : self::SUCCESS;
    }
}

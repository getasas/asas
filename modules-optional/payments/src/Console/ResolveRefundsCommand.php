<?php

declare(strict_types=1);

namespace Modules\Payments\Console;

use Illuminate\Console\Command;
use Modules\Payments\Enums\RefundStatus;
use Modules\Payments\Models\PaymentRefund;
use Modules\Payments\Services\PaymentService;
use Throwable;

/**
 * Settles refunds left pending because the gateway did not answer clearly (RefundInDoubt). Asks the gateway how much
 * it refunded and marks each refund succeeded or failed. Schedule it every few minutes, next to payments:reconcile.
 */
class ResolveRefundsCommand extends Command
{
    protected $signature = 'payments:resolve-refund
        {refund? : Only this refund id}
        {--minutes= : Only refunds pending longer than this (default config payments.resolve_refunds_after_minutes)}
        {--limit=100 : Maximum refunds per run}
        {--succeeded : With a refund id: settle it as succeeded by hand, after checking the gateway dashboard}
        {--failed : With a refund id: settle it as failed by hand, after checking the gateway dashboard}';

    protected $description = 'Ask the gateway about refunds left pending (in doubt) and settle them';

    public function handle(PaymentService $payments): int
    {
        if ($this->option('succeeded') || $this->option('failed')) {
            return $this->settleByHand($payments);
        }

        $minutes = (int) ($this->option('minutes') ?? config('payments.resolve_refunds_after_minutes', 10));

        $query = PaymentRefund::query()->where('status', RefundStatus::Pending)->orderBy('id');

        $refunds = $this->argument('refund') !== null
            ? $query->whereKey((int) $this->argument('refund'))->get()
            : $query->where('created_at', '<=', now()->subMinutes($minutes))->limit(max(1, (int) $this->option('limit')))->get();

        $checked = $settled = $open = $errors = 0;

        foreach ($refunds as $refund) {
            $checked++;

            try {
                $status = $payments->resolveRefund($refund)->status;
                $status === RefundStatus::Pending ? $open++ : $settled++;
                $this->line("Refund {$refund->getKey()}: {$status->value}");
            } catch (Throwable $e) {
                $errors++;
                report($e);
                $this->warn("Refund {$refund->getKey()}: {$e->getMessage()}");
            }
        }

        $this->info("Refunds: {$checked} checked, {$settled} settled, {$open} still pending, {$errors} error(s).");

        return $errors > 0 || $open > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** The way out for a pending refund nothing can look up (in doubt with no gateway id). */
    private function settleByHand(PaymentService $payments): int
    {
        if ($this->option('succeeded') && $this->option('failed')) {
            $this->error('Pass --succeeded or --failed, not both.');

            return self::FAILURE;
        }

        $refund = $this->argument('refund') !== null ? PaymentRefund::query()->find((int) $this->argument('refund')) : null;

        if (! $refund) {
            $this->error('Settling by hand needs the id of an existing refund.');

            return self::FAILURE;
        }

        if ($refund->status !== RefundStatus::Pending) {
            $this->error("Refund {$refund->getKey()} is already {$refund->status->value}.");

            return self::FAILURE;
        }

        $settled = $payments->settleRefundByHand($refund, $this->option('succeeded') ? RefundStatus::Succeeded : RefundStatus::Failed);
        $this->info("Refund {$settled->getKey()}: {$settled->status->value} (settled by hand).");

        return self::SUCCESS;
    }
}

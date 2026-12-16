<?php

declare(strict_types=1);

namespace Modules\Payments\Http\Controllers\Admin;

use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Payments\Models\Payment;
use Modules\Payments\Models\PaymentChargeback;
use Modules\Payments\Models\PaymentRefund;
use Modules\Payments\Services\Chargebacks;
use Modules\Payments\Services\RefundCorrections;

/**
 * What an admin records after checking the gateway's dashboard and dispute report (permission per route, rbac.auto).
 * Amounts are in minor units (halalas). Every action carries the gateway's reference, so recording it twice posts once.
 */
class DisputeController
{
    public function __construct(private readonly Chargebacks $chargebacks, private readonly RefundCorrections $corrections) {}

    /** A chargeback the platform lost. Body: reference (gateway dispute id), amount (default: all that is left), fee, reason, split (optional [{destination, amount}]). */
    public function storeChargeback(Request $request, Payment $payment): JsonResponse
    {
        $data = $request->validate([
            'reference'           => ['required', 'string', 'max:120'],
            'amount'              => ['nullable', 'integer', 'min:1'],
            'fee'                 => ['nullable', 'integer', 'min:0'],
            'reason'              => ['nullable', 'string', 'max:255'],
            'split'               => ['nullable', 'array'],
            'split.*.destination' => ['required', 'string', 'max:191'],
            'split.*.amount'      => ['required', 'integer', 'min:0'],
        ], [], [
            'reference'           => __('Reference'),
            'amount'              => __('Amount'),
            'fee'                 => __('Fee'),
            'reason'              => __('Reason'),
            'split'               => __('Split'),
            'split.*.destination' => __('Destination'),
            'split.*.amount'      => __('Amount'),
        ]);

        $split = isset($data['split']) ? array_map(fn (array $s) => ['destination' => $s['destination'], 'amount' => Money::ofMinor((int) $s['amount'], $payment->currency)], $data['split']) : null;

        $chargeback = $this->chargebacks->record(
            $payment,
            $data['reference'],
            isset($data['amount']) ? Money::ofMinor((int) $data['amount'], $payment->currency) : null,
            (int) ($data['fee'] ?? 0),
            $data['reason'] ?? null,
            $request->user(),
            $split,
        );

        return json($this->present($chargeback), __('Chargeback recorded.'), headerStatus: 201);
    }

    /** The platform won the dispute later: everything but the fee is posted back. */
    public function wonChargeback(Request $request, PaymentChargeback $chargeback): JsonResponse
    {
        return json($this->present($this->chargebacks->won($chargeback, $request->user())));
    }

    /** The split of a refund made in the gateway dashboard. Body: shares [{destination, amount, borne: provider|platform}]. */
    public function refundSplit(Request $request, PaymentRefund $refund): JsonResponse
    {
        $data = $request->validate([
            'shares'               => ['present', 'array'],
            'shares.*.destination' => ['required', 'string', 'max:191'],
            'shares.*.amount'      => ['required', 'integer', 'min:0'],
            'shares.*.borne'       => ['nullable', 'in:provider,platform'],
        ], [], [
            'shares'               => __('Shares'),
            'shares.*.destination' => __('Destination'),
            'shares.*.amount'      => __('Amount'),
            'shares.*.borne'       => __('Borne by'),
        ]);

        $refund = $this->corrections->postSplit($refund, array_map(fn (array $s) => [
            'destination' => $s['destination'],
            'amount'      => Money::ofMinor((int) $s['amount'], $refund->currency),
            'borne'       => $s['borne'] ?? 'provider',
        ], $data['shares']));

        return json(['refund_id' => $refund->getKey(), 'reference' => $refund->reference, 'splits' => $refund->splits]);
    }

    /** A destination's share of a refund that the gateway took from the platform, not from the destination. Body: destination, reference, amount (default the share), note. */
    public function refundBorne(Request $request, PaymentRefund $refund): JsonResponse
    {
        $data = $request->validate([
            'destination' => ['required', 'string', 'max:191'],
            'reference'   => ['required', 'string', 'max:120'],
            'amount'      => ['nullable', 'integer', 'min:1'],
            'note'        => ['nullable', 'string', 'max:255'],
        ], [], [
            'destination' => __('Destination'),
            'reference'   => __('Reference'),
            'amount'      => __('Amount'),
            'note'        => __('Note'),
        ]);

        $entry = $this->corrections->borneByPlatform(
            $refund,
            $data['destination'],
            isset($data['amount']) ? Money::ofMinor((int) $data['amount'], $refund->currency) : null,
            $data['reference'],
            $data['note'] ?? null,
        );

        return json(['refund_id' => $refund->getKey(), 'destination' => $data['destination'], 'ledger_entry_id' => $entry->getKey()]);
    }

    /** @return array<string, mixed> */
    private function present(PaymentChargeback $chargeback): array
    {
        return [
            'id'          => $chargeback->getKey(),
            'payment_id'  => $chargeback->payment_id,
            'reference'   => $chargeback->reference,
            'status'      => $chargeback->status,
            'amount'      => ['minor' => $chargeback->amount, 'amount' => $chargeback->money()->toMajorString(), 'currency' => $chargeback->currency],
            'fee'         => $chargeback->fee,
            'splits'      => $chargeback->splits,
            'reason'      => $chargeback->reason,
            'won_at'      => $chargeback->won_at?->toIso8601String(),
            'recorded_at' => $chargeback->created_at?->toIso8601String(),
        ];
    }
}

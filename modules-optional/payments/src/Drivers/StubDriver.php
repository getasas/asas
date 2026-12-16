<?php

declare(strict_types=1);

namespace Modules\Payments\Drivers;

use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Ledger\Support\Rounding;
use Modules\Payments\Contracts\FindsCharges;
use Modules\Payments\Contracts\GatewayDriver;
use Modules\Payments\Contracts\ReportsSettlements;
use Modules\Payments\Enums\Feature;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Enums\RefundStatus;
use Modules\Payments\Exceptions\DriverUnavailable;
use Modules\Payments\Exceptions\GatewayError;
use Modules\Payments\Exceptions\InvalidWebhookSignature;
use Modules\Payments\Models\Payment;
use Modules\Payments\Models\PaymentCard;
use Modules\Payments\Models\PaymentRefund;
use Modules\Payments\Support\CardData;
use Modules\Payments\Support\FoundCharge;
use Modules\Payments\Support\PaymentResult;
use Modules\Payments\Support\RefundResult;
use Modules\Payments\Support\WebhookEvent;

/**
 * Local development and tests only. It moves no money and REFUSES to exist in production.
 * Webhook: JSON {"id","payment","status"} signed with HMAC-SHA256 of the raw body using APP_KEY,
 * header `x-stub-signature`. Status of a payment is read from meta.stub_status (default pending).
 */
final class StubDriver implements FindsCharges, GatewayDriver, ReportsSettlements
{
    public function __construct()
    {
        if (app()->isProduction()) {
            throw new DriverUnavailable('The stub payment driver cannot run in production.');
        }
    }

    public function name(): string
    {
        return 'stub';
    }

    /**
     * meta.stub_create: ok (default) | refused (a 4xx: nothing made) | timeout (no answer, nothing made) | timeout_created
     * (no answer, but the "gateway" made the charge: findByReference and findCharge see it). Each reference's calls are
     * counted in the cache (`payments.stub.create_calls.<reference>`), so tests can see the gateway was called once.
     */
    public function createPayment(Payment $payment): PaymentResult
    {
        Cache::increment('payments.stub.create_calls.'.$payment->reference);

        $mode = (string) ($payment->meta['stub_create'] ?? 'ok');

        if ($mode === 'refused') {
            throw new GatewayError('stub', 'HTTP 422 refused by the stub', 422);
        }

        if ($mode === 'timeout') {
            throw new GatewayError('stub', 'stub timeout');
        }

        $id = 'stub_'.Str::lower(Str::random(16));
        Cache::forever('payments.stub.charges.'.$payment->reference, [...(array) Cache::get('payments.stub.charges.'.$payment->reference, []), $id]);
        Cache::forever('payments.stub.charge.'.$id, $payment->reference);

        if ($mode === 'timeout_created') {
            throw new GatewayError('stub', 'stub timeout after the charge was made');
        }

        // manual capture: like a gateway form that only authorizes; the client gets the same shape of config as Moyasar's
        $meta = config('payments.capture') === 'manual' ? ['client' => ['type' => 'stub', 'manual' => true, 'given_id' => $id]] : [];

        return new PaymentResult(PaymentStatus::Pending, $id, self::payUrl($id), null, $meta);
    }

    private static function payUrl(string $id): string
    {
        return (string) config('payments.return_url').'?stub='.$id;
    }

    /** The charges the stub "made" under the payment's reference; status from meta.stub_status, amount from meta.stub_found_amount (default the payment's). */
    public function findByReference(Payment $payment): array
    {
        $fresh = Payment::query()->find($payment->getKey()) ?? $payment;

        return array_map(fn (string $id) => self::foundFor($fresh, $id), array_reverse((array) Cache::get('payments.stub.charges.'.$payment->reference, [])));
    }

    public function findCharge(string $gatewayReference): ?FoundCharge
    {
        $reference = Cache::get('payments.stub.charge.'.$gatewayReference);
        $payment   = is_string($reference) ? Payment::query()->where('reference', $reference)->first() : null;

        return $payment === null ? null : self::foundFor($payment, $gatewayReference);
    }

    private static function foundFor(Payment $payment, string $id): FoundCharge
    {
        $status = PaymentStatus::tryFrom((string) ($payment->meta['stub_status'] ?? '')) ?? PaymentStatus::Pending;
        $amount = is_int($payment->meta['stub_found_amount'] ?? null) ? Money::ofMinor($payment->meta['stub_found_amount'], $payment->currency) : $payment->money();

        return new FoundCharge($id, $payment->reference, self::payUrl($id), new PaymentResult($status, $id, self::payUrl($id), $amount), null);
    }

    public function fetchStatus(Payment $payment): PaymentResult
    {
        $status = PaymentStatus::tryFrom((string) ($payment->meta['stub_status'] ?? '')) ?? PaymentStatus::Pending;

        $refunded = $payment->meta['stub_refunded'] ?? null; // total refunded "at the gateway", for refund tests

        // A payment asked to save the card hands it over once paid (a fake Visa 4242), like a gateway's charge object does.
        $card = $status === PaymentStatus::Paid && ($payment->meta['save_card'] ?? false)
            ? self::cardOf((string) $payment->gateway_reference)
            : null;

        return new PaymentResult($status, $payment->gateway_reference, null, $payment->money(), [], is_int($refunded) ? $refunded : null, $status === PaymentStatus::Paid ? self::feeOf($payment) : null, $card);
    }

    /**
     * Charging a saved card, answer read from meta.stub_charge on the payment (set through the create options):
     * paid (default) | declined (the card is refused: failed) | pending | refused (a 4xx error) | timeout (no answer).
     * Each reference is counted in the cache, so tests can see how often the gateway was called.
     */
    public function chargeSaved(Payment $payment, PaymentCard $card): PaymentResult
    {
        Cache::increment('payments.stub.charge_calls.'.$payment->reference);

        $id = 'stub_ch_'.Str::lower(Str::random(12));

        // The payment's own meta wins; `config('payments.stub_charge')` lets another module's tests decline every charge (stub only).
        return match ($payment->meta['stub_charge'] ?? config('payments.stub_charge', 'paid')) {
            'declined' => new PaymentResult(PaymentStatus::Failed, $id),
            'pending'  => new PaymentResult(PaymentStatus::Pending, $id),
            'refused'  => throw new GatewayError('stub', 'HTTP 422 refused by the stub', 422),
            'timeout'  => throw new GatewayError('stub', 'stub timeout'),
            default    => new PaymentResult(PaymentStatus::Paid, $id, null, $payment->money()),
        };
    }

    /**
     * The fake fee the stub reports for a paid payment: config payments.stub_fee_percent (default 0 = none) of the amount, half-up, or the
     * minor units in meta.stub_fee (0 = the stub reports no fee).
     */
    public static function feeOf(Payment $payment): ?int
    {
        $fee = is_int($payment->meta['stub_fee'] ?? null)
            ? $payment->meta['stub_fee']
            : Rounding::percentOf($payment->amount, (string) config('payments.stub_fee_percent', '0'));

        return $fee > 0 ? $fee : null;
    }

    public function parseWebhook(string $rawBody, array $headers): WebhookEvent
    {
        $expected = hash_hmac('sha256', $rawBody, (string) config('app.key'));

        if (! hash_equals($expected, $headers['x-stub-signature'] ?? '')) {
            throw new InvalidWebhookSignature;
        }

        $data = json_decode($rawBody, true);

        if (! is_array($data) || ! isset($data['id'])) {
            throw new InvalidWebhookSignature;
        }

        $status = PaymentStatus::tryFrom((string) ($data['status'] ?? ''));
        $ref    = isset($data['payment']) ? (string) $data['payment'] : null;

        // Like a gateway's charge object, a paid event hands over the fake card; it is kept only when the payment asked to save it.
        $card = $status === PaymentStatus::Paid && $ref !== null ? self::cardOf($ref) : null;

        return new WebhookEvent((string) $data['id'], 'stub', $ref, $status, $data, $card);
    }

    /** The stub's fake Visa 4242, one per payment (the token comes from the gateway reference, so the webhook and a fetch give the same card). */
    private static function cardOf(string $gatewayReference): CardData
    {
        return new CardData('stub_card_'.$gatewayReference, 'visa', '4242', 12, (int) now()->addYears(3)->format('Y'));
    }

    public function confirmsByFetch(): bool
    {
        return false;
    }

    public const FEATURES = ['pay', 'refund', 'capture', 'split', 'charge_saved'];

    public function supports(Feature $feature): bool
    {
        return in_array($feature->value, self::FEATURES, true);
    }

    /** meta.stub_capture: ok (default) | refused (a 4xx) | timeout (no answer; the service then fetches meta.stub_status). */
    public function capture(Payment $payment): PaymentResult
    {
        return $this->settleAuthorization($payment, PaymentStatus::Paid);
    }

    public function void(Payment $payment): PaymentResult
    {
        return $this->settleAuthorization($payment, PaymentStatus::Voided);
    }

    private function settleAuthorization(Payment $payment, PaymentStatus $to): PaymentResult
    {
        Cache::increment('payments.stub.capture_calls.'.$payment->getKey());

        return match ($payment->meta['stub_capture'] ?? 'ok') {
            'refused' => throw new GatewayError('stub', 'HTTP 422 refused by the stub', 422),
            'timeout' => throw new GatewayError('stub', 'stub timeout'),
            default   => new PaymentResult($to, $payment->gateway_reference, null, $payment->money(), [], null, $to === PaymentStatus::Paid ? self::feeOf($payment) : null),
        };
    }

    /**
     * The answer is read from meta.stub_refund: succeeded (default) | refused (a 4xx) | timeout (no answer) | pending.
     * Each refund reference is counted in the cache, so tests can see how often the gateway was called.
     */
    public function refund(Payment $payment, PaymentRefund $refund): RefundResult
    {
        Cache::increment('payments.stub.refund_calls.'.$refund->reference);

        return match ($payment->meta['stub_refund'] ?? 'succeeded') {
            'refused' => throw new GatewayError('stub', 'HTTP 422 refused by the stub', 422),
            'timeout' => throw new GatewayError('stub', 'stub timeout'),
            'pending' => new RefundResult(RefundStatus::Pending),
            default   => new RefundResult(RefundStatus::Succeeded, 'stub_rf_'.Str::lower(Str::random(10)), null, $this->feeReturned($payment, $refund)),
        };
    }

    /**
     * The fee the stub gives back with a refund: the payment's fee in proportion to the refunded total, on the running
     * total (so the pieces add up to the fee and never more), unless meta.stub_fee_refund is `none` (like a gateway that keeps it).
     */
    private function feeReturned(Payment $payment, PaymentRefund $refund): ?int
    {
        $fee = (int) $payment->gateway_fee;

        if ($fee <= 0 || ($payment->meta['stub_fee_refund'] ?? 'proportional') === 'none') {
            return null;
        }

        $before = (int) $payment->refunds()->where('id', '!=', $refund->getKey())->where('status', RefundStatus::Succeeded)->sum('amount');
        $given  = (int) $payment->refunds()->where('id', '!=', $refund->getKey())->where('status', RefundStatus::Succeeded)->sum('gateway_fee_returned');
        $due    = intdiv(2 * $fee * ($before + $refund->amount) + $payment->amount, 2 * $payment->amount); // half-up of fee x refunded / amount

        return max(0, min($due, $fee) - $given) ?: null;
    }

    /** meta.stub_refund_lookup: succeeded | failed | pending; unset = the stub cannot look refunds up. */
    public function fetchRefund(Payment $payment, PaymentRefund $refund): ?RefundResult
    {
        $status = RefundStatus::tryFrom((string) ($payment->meta['stub_refund_lookup'] ?? ''));

        return $status && $refund->gateway_refund_id !== null ? new RefundResult($status, $refund->gateway_refund_id) : null;
    }

    /**
     * A fake report for development and tests: what the splits of the payments paid in the window came to, less the
     * destination parts of the refunds settled in it. `Cache::put('payments.stub.settlement_report', [...])` replaces it
     * with the given rows, to show a gateway that disagrees with the ledger.
     */
    public function settlementReport(CarbonInterface $from, CarbonInterface $to): array
    {
        $fixed = Cache::get('payments.stub.settlement_report');

        if (is_array($fixed)) {
            return $fixed;
        }

        $paid = DB::table('payment_splits as s')->join('payments as p', 'p.id', '=', 's.payment_id')
            ->where('p.driver', 'stub')->whereNotNull('p.paid_at')->where('p.paid_at', '>=', $from)->where('p.paid_at', '<', $to)
            ->groupBy('s.destination', 's.currency')->selectRaw('s.destination, s.currency, sum(s.amount) as minor')->get();

        $totals = [];

        foreach ($paid as $row) {
            $totals[$row->destination.'|'.$row->currency] = (int) $row->minor;
        }

        $refunds = DB::table('payment_refunds as r')->join('payments as p', 'p.id', '=', 'r.payment_id')
            ->where('p.driver', 'stub')->where('r.status', RefundStatus::Succeeded->value)->whereNotNull('r.splits')
            ->where('r.settled_at', '>=', $from)->where('r.settled_at', '<', $to)->get(['r.splits', 'r.currency']);

        foreach ($refunds as $refund) {
            foreach (json_decode((string) $refund->splits, true) ?: [] as $part) {
                $key          = $part['destination'].'|'.$refund->currency;
                $totals[$key] = ($totals[$key] ?? 0) - (int) $part['amount'];
            }
        }

        $report = [];

        foreach ($totals as $key => $minor) {
            [$destination, $currency] = explode('|', $key);
            $report[]                 = ['destination' => $destination, 'currency' => $currency, 'paid_minor' => $minor];
        }

        return $report;
    }
}

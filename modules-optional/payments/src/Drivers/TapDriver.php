<?php

declare(strict_types=1);

namespace Modules\Payments\Drivers;

use App\Support\Money;
use Illuminate\Http\Client\PendingRequest;
use Modules\Payments\Contracts\FindsCharges;
use Modules\Payments\Enums\PaymentStatus;
use Modules\Payments\Enums\RefundStatus;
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
 * Tap Payments charge with a redirect. Bearer secret key, amounts in MAJOR units (decimal).
 * Webhook authenticity: header `hashstring` = HMAC-SHA256(secret key) of
 * x_id{id}x_amount{amount}x_currency{currency}x_gateway_reference{gateway.reference}x_payment_reference{reference.payment}x_status{status}x_created{created}.
 *
 * Split (payments.split = on): the charge carries `destinations` (Tap Marketplace); Tap pays each destination its
 * part and the rest settles to the platform. A refund carries the same destinations, so each gives back its share.
 * Written from Tap's public docs and verified with Http::fake only.
 */
final class TapDriver extends AbstractDriver implements FindsCharges
{
    public const FEATURES = ['pay', 'refund', 'split', 'charge_saved'];

    public function name(): string
    {
        return 'tap';
    }

    private function auth(): PendingRequest
    {
        return $this->client()->withToken($this->required('secret_key'));
    }

    public function createPayment(Payment $payment): PaymentResult
    {
        $body = [
            'amount'      => $payment->money()->toMajorString(),
            'currency'    => $payment->currency,
            'description' => $payment->meta['description'] ?? 'Payment '.$payment->reference,
            'reference'   => ['transaction' => $payment->reference, 'order' => $payment->reference],
            'customer'    => ['first_name' => $payment->user?->full_name ?: 'Customer', 'email' => $payment->user?->email],
            'source'      => ['id' => 'src_all'],
            'post'        => ['url' => $this->webhookUrl()],
            'redirect'    => ['url' => $this->returnUrl()],
        ];

        if ($payment->meta['save_card'] ?? false) {
            $body['save_card'] = true; // Tap keeps the card for this customer and returns its id with the paid charge
        }

        $splits = $payment->splits()->orderBy('destination')->get(['destination', 'amount', 'currency']);

        if ($splits->isNotEmpty()) {
            $body['destinations'] = ['destination' => $this->destinations($splits->map(fn ($row) => ['destination' => $row->destination, 'amount' => $row->amount])->all(), $payment->currency)];
        }

        $data = $this->send($this->auth(), 'POST', $this->baseUrl().'/charges', $body);

        $url = $data['transaction']['url'] ?? null;

        if (! isset($data['id']) || ! is_string($url)) {
            throw new GatewayError($this->name(), 'Charge response without id or transaction url');
        }

        return new PaymentResult(PaymentStatus::Pending, (string) $data['id'], $url);
    }

    public function fetchStatus(Payment $payment): PaymentResult
    {
        $data = $this->send($this->auth(), 'GET', $this->baseUrl().'/charges/'.$payment->gateway_reference);

        $status = self::map($data['status'] ?? null);
        $card   = $status === PaymentStatus::Paid && ($payment->meta['save_card'] ?? false) ? self::cardFrom($data) : null;

        return new PaymentResult($status, $payment->gateway_reference, null, $this->majorMoney($data['amount'] ?? null, $data['currency'] ?? null), [], null, null, $card);
    }

    /**
     * The charges Tap holds under our reference: POST /charges/list filtered by `reference.transaction` (an array), within
     * a day either side of the payment's creation (`period.date` in epoch milliseconds), at most 50. Used when the create
     * call got no answer. Written from developers.tap.company/reference/list-all-charges, verified with Http::fake only.
     */
    public function findByReference(Payment $payment): array
    {
        $created = ($payment->created_at ?? now())->copy();

        $data = $this->send($this->auth(), 'POST', $this->baseUrl().'/charges/list', [
            'period'    => ['date' => ['from' => (string) $created->copy()->subDay()->getTimestampMs(), 'to' => (string) now()->addDay()->getTimestampMs()]],
            'limit'     => 50,
            'reference' => ['transaction' => [$payment->reference]],
        ]);

        $charges = is_array($data['charges'] ?? null) ? $data['charges'] : [];

        return array_values(array_filter(array_map(fn ($charge) => is_array($charge) ? $this->found($charge) : null, $charges)));
    }

    /** GET /charges/{id} through the secret key: the charge a verified webhook names, with the reference we gave it. 404: null. */
    public function findCharge(string $gatewayReference): ?FoundCharge
    {
        try {
            $data = $this->send($this->auth(), 'GET', $this->baseUrl().'/charges/'.rawurlencode($gatewayReference));
        } catch (GatewayError $e) {
            if ($e->gatewayStatus === 404) {
                return null;
            }

            throw $e;
        }

        return $this->found($data);
    }

    /**
     * A Tap charge object as a FoundCharge: id, reference.transaction, transaction.url, status and amount, and the
     * destinations when Tap echoes them (its docs show them on the request only; null = not reported, not checked).
     *
     * @param  array<string, mixed>  $data
     */
    private function found(array $data): ?FoundCharge
    {
        if (! isset($data['id']) || ! is_string($data['id']) || $data['id'] === '') {
            return null;
        }

        $reference = $data['reference']['transaction']    ?? null;
        $url       = $data['transaction']['url']          ?? null;
        $rows      = $data['destinations']['destination'] ?? null;
        $split     = null;

        if (is_array($rows)) {
            $split = [];

            foreach ($rows as $row) {
                $money = is_array($row) ? $this->majorMoney($row['amount'] ?? null, $row['currency'] ?? null) : null;

                if ($money === null || ! isset($row['id'])) {
                    $split = null; // unreadable: not checked rather than wrongly refused

                    break;
                }

                $split[(string) $row['id']] = ($split[(string) $row['id']] ?? 0) + $money->minor;
            }
        }

        return new FoundCharge(
            $data['id'],
            is_string($reference) && $reference !== '' ? $reference : null,
            is_string($url) ? $url : null,
            new PaymentResult(self::map($data['status'] ?? null), $data['id'], is_string($url) ? $url : null, $this->majorMoney($data['amount'] ?? null, $data['currency'] ?? null)),
            $split,
        );
    }

    /**
     * The card Tap saved on a paid charge (`save_card`): the card id, the customer id and, when Tap gives one, the
     * payment agreement that lets the merchant charge it again. Null when Tap did not return a card id.
     *
     * @param  array<string, mixed>  $data  a Tap charge object
     */
    private static function cardFrom(array $data): ?CardData
    {
        $card = is_array($data['card'] ?? null) ? $data['card'] : [];
        $id   = $card['id'] ?? null;

        if (! is_string($id) || $id === '') {
            return null;
        }

        $customer  = is_array($data['customer'] ?? null) ? $data['customer'] : [];
        $agreement = is_array($data['payment_agreement'] ?? null) ? ($data['payment_agreement']['id'] ?? null) : null;

        return new CardData(
            $id,
            isset($card['brand']) ? strtolower((string) $card['brand']) : null,
            isset($card['last_four']) ? substr((string) $card['last_four'], -4) : null,
            isset($card['exp_month']) ? (int) $card['exp_month'] : null,
            isset($card['exp_year']) ? self::fullYear((int) $card['exp_year']) : null,
            isset($customer['id']) ? (string) $customer['id'] : null,
            is_string($agreement) && $agreement !== '' ? ['payment_agreement' => $agreement] : [],
        );
    }

    private static function fullYear(int $year): int
    {
        return $year < 100 ? 2000 + $year : $year;
    }

    /**
     * Charge a saved card with the customer absent: a token is made from the saved card (POST /tokens), then a charge
     * is made with it as the source, merchant-initiated and without redirect. A charge that Tap leaves INITIATED (it
     * needs the customer, for example 3-D Secure) is pending here and never completes by itself: the caller treats it
     * as not paid. Written from Tap's public docs and verified with Http::fake only.
     */
    public function chargeSaved(Payment $payment, PaymentCard $card): PaymentResult
    {
        $token = $this->send($this->auth(), 'POST', $this->baseUrl().'/tokens', [
            'saved_card' => ['card_id' => $card->token, 'customer_id' => (string) $card->customer_ref],
        ]);

        if (! isset($token['id'])) {
            throw new GatewayError($this->name(), 'Token response without id', 422);
        }

        $body = [
            'amount'             => $payment->money()->toMajorString(),
            'currency'           => $payment->currency,
            'description'        => $payment->meta['description'] ?? 'Payment '.$payment->reference,
            'reference'          => ['transaction' => $payment->reference, 'order' => $payment->reference],
            'customer'           => ['id' => (string) $card->customer_ref],
            'source'             => ['id' => (string) $token['id']],
            'customer_initiated' => false,
            'post'               => ['url' => $this->webhookUrl()],
            'redirect'           => ['url' => $this->returnUrl()],
        ];

        if (isset($card->extra['payment_agreement'])) {
            $body['payment_agreement'] = ['id' => $card->extra['payment_agreement']];
        }

        $data = $this->send($this->auth(), 'POST', $this->baseUrl().'/charges', $body);

        if (! isset($data['id'])) {
            throw new GatewayError($this->name(), 'Charge response without id');
        }

        return new PaymentResult(self::map($data['status'] ?? null), (string) $data['id'], null, $this->majorMoney($data['amount'] ?? null, $data['currency'] ?? null));
    }

    /**
     * POST /refunds on the charge, in major units, with our refund reference as the merchant reference. A split
     * payment's refund sends the destinations' shares. REFUNDED succeeds, a refusal status fails, anything else
     * (INITIATED, PENDING) stays pending. No `post` URL: Tap's refund webhook is not a charge and is not handled.
     */
    public function refund(Payment $payment, PaymentRefund $refund): RefundResult
    {
        $body = [
            'charge_id' => $payment->gateway_reference,
            'amount'    => $refund->money()->toMajorString(),
            'currency'  => $refund->currency,
            'reason'    => $refund->reason ?: 'requested_by_customer',
            'reference' => ['merchant' => $refund->reference],
        ];

        if ($refund->splits) {
            $body['destinations'] = ['destination' => $this->destinations($refund->splits, $refund->currency)];
        }

        return self::refundResult($this->send($this->auth(), 'POST', $this->baseUrl().'/refunds', $body));
    }

    /** GET /refunds/{id}: Tap often answers a refund INITIATED or PENDING; payments:resolve-refund asks again here. */
    public function fetchRefund(Payment $payment, PaymentRefund $refund): ?RefundResult
    {
        if ($refund->gateway_refund_id === null) {
            return null;
        }

        return self::refundResult($this->send($this->auth(), 'GET', $this->baseUrl().'/refunds/'.rawurlencode($refund->gateway_refund_id)));
    }

    /** @param array<string, mixed> $data a Tap refund object */
    private static function refundResult(array $data): RefundResult
    {
        $id = isset($data['id']) ? (string) $data['id'] : null;

        return match ($data['status'] ?? null) {
            'REFUNDED'                                              => new RefundResult(RefundStatus::Succeeded, $id),
            'FAILED', 'DECLINED', 'CANCELLED', 'RESTRICTED', 'VOID' => new RefundResult(RefundStatus::Failed, $id, 'Tap refund '.$data['status']),
            default                                                 => new RefundResult(RefundStatus::Pending, $id),
        };
    }

    /**
     * Tap destination entries, amounts converted from minor units with integer math (Money::toMajorString).
     *
     * @param  iterable<array{destination: string, amount: int}>  $shares
     * @return list<array{id: string, amount: string, currency: string}>
     */
    private function destinations(iterable $shares, string $currency): array
    {
        $out = [];

        foreach ($shares as $share) {
            $out[] = ['id' => (string) $share['destination'], 'amount' => Money::ofMinor((int) $share['amount'], $currency)->toMajorString(), 'currency' => $currency];
        }

        return $out;
    }

    public function parseWebhook(string $rawBody, array $headers): WebhookEvent
    {
        $data = json_decode($rawBody, true);

        if (! is_array($data) || ! isset($data['id'], $data['amount'], $data['currency'], $data['status'])) {
            throw new InvalidWebhookSignature;
        }

        $amount = number_format((float) $data['amount'], Money::exponent((string) $data['currency']), '.', '');
        $string = 'x_id'.$data['id'].'x_amount'.$amount.'x_currency'.$data['currency']
            .'x_gateway_reference'.($data['gateway']['reference'] ?? '').'x_payment_reference'.($data['reference']['payment'] ?? '')
            .'x_status'.$data['status'].'x_created'.($data['transaction']['created'] ?? $data['created'] ?? '');

        if (! hash_equals(hash_hmac('sha256', $string, $this->required('secret_key')), $headers['hashstring'] ?? '')) {
            throw new InvalidWebhookSignature;
        }

        // Tap sends one webhook per status of the same charge, so the status is part of the event id.
        return new WebhookEvent($data['id'].':'.$data['status'], 'charge', (string) $data['id'], self::map($data['status']), $data);
    }

    public static function map(mixed $status): PaymentStatus
    {
        return match ($status) {
            'CAPTURED'                                                                       => PaymentStatus::Paid,
            'FAILED', 'DECLINED', 'CANCELLED', 'ABANDONED', 'RESTRICTED', 'VOID', 'TIMEDOUT' => PaymentStatus::Failed,
            default                                                                          => PaymentStatus::Pending,
        };
    }
}
